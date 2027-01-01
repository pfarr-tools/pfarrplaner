<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace App\Publications;

use App\Models\People\User;
use App\Models\Publication;
use App\Outbox\OutboxService;
use App\Publications\Contracts\PublicationAdapter;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Verwaltet Freigabe, Outbox-Zustellung, Status und Rücknahme von Publikationen.
 */
class PublicationService
{
    /**
     * Erzeugt den Dienst mit persistenter Outbox und Freigabeprüfung.
     */
    public function __construct(
        private readonly OutboxService $outbox,
        private readonly PublicationReleaseGuard $guard,
    ) {}

    /**
     * Legt eine idempotente Veröffentlichung an und reiht die Zustellung ein.
     *
     * Eine bereits zurückgenommene Veröffentlichung mit identischem Schlüssel
     * wird reaktiviert und erneut über die Outbox zugestellt.
     */
    public function publish(PublicationPayload $payload, ?User $actor = null, ?string $deduplicationKey = null): Publication
    {
        $payload = $this->guard->release($payload, $actor);
        $key = $deduplicationKey ?? hash(
            'sha256',
            $payload->sourceType.'|'.$payload->sourceId.'|'.$payload->channel.'|'.$payload->title.'|'.$payload->body,
        );
        $existing = Publication::query()->where('deduplication_key', $key)->first();
        if ($existing instanceof Publication) {
            if ($existing->status !== PublicationStatus::WITHDRAWN) {
                return $existing;
            }
            $existing->update([
                'status' => PublicationStatus::PENDING,
                'payload' => $payload->toArray(),
                'external_id' => null,
                'last_error' => null,
                'published_by' => $actor?->id,
                'published_at' => null,
                'withdrawn_at' => null,
            ]);
            $this->enqueue($existing, $this->idempotencyKey('publication:'.$existing->id.':reopen'));

            return $existing->refresh();
        }
        $publication = Publication::query()->create([
            'source_type' => $payload->sourceType,
            'source_id' => $payload->sourceId,
            'channel' => $payload->channel,
            'status' => PublicationStatus::PENDING,
            'payload' => $payload->toArray(),
            'deduplication_key' => $key,
            'published_by' => $actor?->id,
        ]);
        $this->enqueue($publication, 'publication:'.$publication->id);

        return $publication;
    }

    /**
     * Stellt eine Publikation über den konfigurierten Kanaladapter zu.
     *
     * Fehler markieren die Publikation als fehlgeschlagen und werden an die
     * Outbox weitergegeben, damit Backoff und Wiederholung greifen.
     */
    public function deliver(int $publicationId): void
    {
        $publication = Publication::query()->find($publicationId);
        if (! $publication instanceof Publication
            || $publication->status === PublicationStatus::DELIVERED
            || $publication->status === PublicationStatus::WITHDRAWN) {
            return;
        }
        try {
            $adapter = $this->adapterFor($publication->channel);
            $externalId = $adapter->deliver($publication);
            $publication->update([
                'status' => PublicationStatus::DELIVERED,
                'external_id' => $externalId,
                'published_at' => now(),
                'last_error' => null,
            ]);
        } catch (Throwable $exception) {
            $publication->update([
                'status' => PublicationStatus::FAILED,
                'last_error' => mb_substr($exception->getMessage(), 0, 2000),
            ]);
            throw $exception;
        }
    }

    /**
     * Nimmt eine Veröffentlichung zurück; die Operation ist idempotent.
     *
     * Schlägt die Rücknahme beim Adapter fehl, bleibt der bisherige Status
     * erhalten und die Fehlerursache wird am Datensatz vermerkt.
     */
    public function withdraw(Publication $publication): Publication
    {
        $publication->refresh();
        if ($publication->status === PublicationStatus::WITHDRAWN) {
            return $publication;
        }
        try {
            if ($publication->status === PublicationStatus::DELIVERED) {
                $this->adapterFor($publication->channel)->withdraw($publication);
            }
        } catch (Throwable $exception) {
            $publication->update(['last_error' => mb_substr($exception->getMessage(), 0, 2000)]);
            throw $exception;
        }
        $publication->update([
            'status' => PublicationStatus::WITHDRAWN,
            'withdrawn_at' => now(),
            'last_error' => null,
        ]);

        return $publication;
    }

    /**
     * Plant eine erneute Zustellung für eine noch nicht zugestellte Publikation.
     */
    public function retry(Publication|int $publication): Publication
    {
        if (is_int($publication)) {
            $found = Publication::query()->find($publication);
            if (! $found instanceof Publication) {
                throw new RuntimeException('Publikation wurde nicht gefunden.');
            }

            return $this->retryPublication($found);
        }

        return $this->retryPublication($publication);
    }

    /**
     * Plant die erneute Zustellung eines geladenen Publikationsmodells ein.
     */
    private function retryPublication(Publication $publication): Publication
    {
        $publication->refresh();
        if ($publication->status === PublicationStatus::DELIVERED
            || $publication->status === PublicationStatus::WITHDRAWN) {
            return $publication;
        }
        $publication->update([
            'status' => PublicationStatus::PENDING,
            'last_error' => null,
        ]);
        $this->enqueue($publication, $this->idempotencyKey('publication:'.$publication->id.':retry'));

        return $publication;
    }

    /**
     * Plant alle fehlgeschlagenen Publikationen bis zur angegebenen Grenze erneut ein.
     */
    public function retryFailed(int $limit = 100): int
    {
        $publications = Publication::query()
            ->where('status', PublicationStatus::FAILED)
            ->orderBy('id')
            ->limit($limit)
            ->get();
        $count = 0;
        foreach ($publications as $publication) {
            if ($publication instanceof Publication) {
                $this->retry($publication);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Prüft, ob für einen Kanal ein gültiger Delivery-Adapter konfiguriert ist.
     */
    public function supports(string $channel): bool
    {
        $configured = config('publications.adapters.'.$channel);

        return is_string($configured)
            && class_exists($configured)
            && is_subclass_of($configured, PublicationAdapter::class);
    }

    /**
     * Liefert eine neue kanalbezogene Idempotenzkennung.
     */
    public function idempotencyKey(string $prefix): string
    {
        return $prefix.':'.Str::uuid();
    }

    /**
     * Reiht eine Publikationszustellung in die Outbox ein.
     */
    private function enqueue(Publication $publication, string $deduplicationKey): void
    {
        $this->outbox->enqueue(
            PublicationDeliveryHandler::class,
            ['publication_id' => $publication->id],
            $deduplicationKey,
        );
    }

    /**
     * Löst den konfigurierten Delivery-Adapter für einen Kanal auf.
     */
    private function adapterFor(string $channel): PublicationAdapter
    {
        $configured = config('publications.adapters.'.$channel);
        if (! is_string($configured) || ! class_exists($configured)) {
            throw new RuntimeException('Kein Delivery-Adapter für Kanal '.$channel.' konfiguriert.');
        }
        $adapter = app($configured);
        if (! $adapter instanceof PublicationAdapter) {
            throw new RuntimeException('Ungültiger Delivery-Adapter für Kanal '.$channel.'.');
        }

        return $adapter;
    }
}
