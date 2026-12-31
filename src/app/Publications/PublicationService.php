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

/**
 * Verwaltet Freigabe, Outbox-Zustellung und Rücknahme von Publikationen.
 */
class PublicationService
{
    /**
     * Erzeugt den Dienst mit der persistenten Outbox.
     */
    public function __construct(private readonly OutboxService $outbox) {}

    /**
     * Legt eine idempotente Veröffentlichung an und reiht die Zustellung ein.
     */
    public function publish(PublicationPayload $payload, ?User $actor = null, ?string $deduplicationKey = null): Publication
    {
        if ($payload->sourceType === '' || $payload->sourceId === '' || $payload->channel === '') {
            throw new RuntimeException('Quelle und Kanal sind für eine Publikation erforderlich.');
        }
        $key = $deduplicationKey ?? hash('sha256', $payload->sourceType.'|'.$payload->sourceId.'|'.$payload->channel.'|'.$payload->title.'|'.$payload->body);
        $existing = Publication::query()->where('deduplication_key', $key)->first();
        if ($existing instanceof Publication) {
            return $existing;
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
        $this->outbox->enqueue(
            PublicationDeliveryHandler::class,
            ['publication_id' => $publication->id],
            'publication:'.$publication->id,
        );

        return $publication;
    }

    /**
     * Stellt eine Publikation über den konfigurierten Kanaladapter zu.
     */
    public function deliver(int $publicationId): void
    {
        $publication = Publication::query()->find($publicationId);
        if (! $publication instanceof Publication || $publication->status === PublicationStatus::DELIVERED || $publication->status === PublicationStatus::WITHDRAWN) {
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
        } catch (\Throwable $exception) {
            $publication->update(['last_error' => mb_substr($exception->getMessage(), 0, 2000)]);
            throw $exception;
        }
    }

    /**
     * Nimmt eine Veröffentlichung zurück; die Operation ist idempotent.
     */
    public function withdraw(Publication $publication): Publication
    {
        $publication->refresh();
        if ($publication->status === PublicationStatus::WITHDRAWN) {
            return $publication;
        }
        if ($publication->status === PublicationStatus::DELIVERED) {
            $this->adapterFor($publication->channel)->withdraw($publication);
        }
        $publication->update([
            'status' => PublicationStatus::WITHDRAWN,
            'withdrawn_at' => now(),
        ]);

        return $publication;
    }

    /**
     * Liefert eine neue kanalbezogene Idempotenzkennung.
     */
    public function idempotencyKey(string $prefix): string
    {
        return $prefix.':'.Str::uuid();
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
