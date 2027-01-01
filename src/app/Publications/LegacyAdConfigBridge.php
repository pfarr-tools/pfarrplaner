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

use App\Models\Ads\AdConfig;
use App\Models\People\User;
use App\Models\Publication;
use App\Models\Service;
use App\Services\ServicePresentationService;
use RuntimeException;

/**
 * Überführt kompatible Legacy-AdConfig-Einstellungen in freigegebene Publikationen.
 */
class LegacyAdConfigBridge
{
    /**
     * Erzeugt die Brücke mit Publikations- und Präsentationsdienst.
     */
    public function __construct(
        private readonly PublicationService $publications,
        private readonly ServicePresentationService $presentation,
    ) {}

    /**
     * Prüft, ob für die Konfiguration ein Delivery-Adapter konfiguriert ist.
     */
    public function supports(AdConfig $config): bool
    {
        return $this->publications->supports($this->channel($config));
    }

    /**
     * Erzeugt eine datensparsame Nutzlast aus AdConfig und Gottesdienst.
     *
     * Der Titel wird ohne Kasualien-Namen gebildet, damit Trauungs-, Trauer-
     * und Taufdaten nicht in einen externen Publikations-Snapshot gelangen.
     */
    public function payload(AdConfig $config, Service $service): PublicationPayload
    {
        $title = $this->presentation->titleText($service, false, true);
        $body = is_string($config->ad_text) && $config->ad_text !== ''
            ? $config->ad_text
            : $this->presentation->descriptionText($service, ['baptism', 'eucharist']);
        $channel = $this->channel($config);

        return new PublicationPayload(
            sourceType: 'ad_config',
            sourceId: $this->identifier($config->getKey()),
            channel: $channel,
            title: $title,
            body: $body,
            target: [
                'city_id' => $service->city_id,
                'type' => $channel === 'communiapp' ? 'event' : 'story',
            ],
            metadata: [
                'service_id' => $service->getKey(),
                'ad_config_id' => $config->getKey(),
                'offset' => (int) ($config->offset ?? 0),
                'starts_at' => $service->date?->toIso8601String(),
                'location' => $this->presentation->locationText($service),
            ],
        );
    }

    /**
     * Publiziert eine AdConfig idempotent über die entkoppelte Publikationsschicht.
     *
     * Frühere aktive Publikationen derselben Konfiguration und desselben Kanals
     * werden vor der neuen Zustellung zurückgenommen, damit keine veralteten
     * oder doppelten externen Einträge verbleiben.
     */
    public function publish(AdConfig $config, Service $service, ?User $actor = null): Publication
    {
        $payload = $this->payload($config, $service);
        $key = $this->deduplicationKey($config, $payload);
        $existing = Publication::query()->where('deduplication_key', $key)->first();
        if (! $existing instanceof Publication || $existing->status === PublicationStatus::WITHDRAWN) {
            $this->withdrawSuperseded($config, $key);
        }
        $publication = $this->publications->publish($payload, $actor, $key);
        $this->withdrawSuperseded($config, $key, $publication->id);

        return $publication;
    }

    /**
     * Publiziert alle unterstützten Werbeeinstellungen eines Gottesdiensts.
     *
     * @return list<Publication>
     */
    public function publishForService(Service $service, ?User $actor = null): array
    {
        $publications = [];
        foreach ($service->adConfigs()->get() as $config) {
            if ($config instanceof AdConfig && $this->supports($config)) {
                $publications[] = $this->publish($config, $service, $actor);
            }
        }

        return $publications;
    }

    /**
     * Nimmt alle Publikationen einer AdConfig zurück.
     */
    public function withdraw(AdConfig $config): int
    {
        $count = 0;
        $publications = Publication::query()
            ->where('source_type', 'ad_config')
            ->where('source_id', $this->identifier($config->getKey()))
            ->get();
        foreach ($publications as $publication) {
            if ($publication instanceof Publication) {
                $this->publications->withdraw($publication);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Nimmt alle Publikationen der Werbeeinstellungen eines Gottesdiensts zurück.
     */
    public function withdrawForService(Service $service): int
    {
        $count = 0;
        foreach ($service->adConfigs()->withTrashed()->get() as $config) {
            if ($config instanceof AdConfig) {
                $count += $this->withdraw($config);
            }
        }

        return $count;
    }

    /**
     * Nimmt ältere aktive Publikationen derselben Quelle zurück.
     */
    private function withdrawSuperseded(AdConfig $config, string $currentKey, ?int $exceptId = null): void
    {
        $query = Publication::query()
            ->where('source_type', 'ad_config')
            ->where('source_id', $this->identifier($config->getKey()))
            ->where('deduplication_key', '!=', $currentKey)
            ->where('status', '!=', PublicationStatus::WITHDRAWN);
        if ($exceptId !== null) {
            $query->whereKeyNot($exceptId);
        }
        foreach ($query->get() as $publication) {
            if ($publication instanceof Publication) {
                $this->publications->withdraw($publication);
            }
        }
    }

    /**
     * Bildet einen aus Konfigurationsstand und komplettem Payload gebildeten Schlüssel.
     */
    private function deduplicationKey(AdConfig $config, PublicationPayload $payload): string
    {
        $payloadJson = json_encode($payload->toArray(), JSON_THROW_ON_ERROR);

        return hash('sha256', implode('|', [
            'ad_config',
            $this->identifier($config->getKey()),
            $config->updated_at?->toIso8601String() ?? '',
            $payloadJson,
        ]));
    }

    /**
     * Liefert den normalisierten Kanal-Slug einer Konfiguration.
     */
    private function channel(AdConfig $config): string
    {
        return is_string($config->slug) && $config->slug !== '' ? $config->slug : 'general';
    }

    /**
     * Normalisiert eine Modellkennung als nichtleeren Text.
     */
    private function identifier(mixed $value): string
    {
        if (is_int($value) || (is_string($value) && $value !== '')) {
            return (string) $value;
        }

        throw new RuntimeException('AdConfig besitzt keine gültige Kennung.');
    }
}
