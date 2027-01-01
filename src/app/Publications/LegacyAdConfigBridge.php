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
     * Erzeugt eine datensparsame Nutzlast aus AdConfig und Gottesdienst.
     */
    public function payload(AdConfig $config, Service $service): PublicationPayload
    {
        $title = $this->presentation->titleText($service, false, false);
        $body = is_string($config->ad_text) && $config->ad_text !== ''
            ? $config->ad_text
            : $this->presentation->descriptionText($service, ['baptism', 'eucharist']);
        $channel = is_string($config->slug) && $config->slug !== '' ? $config->slug : 'general';

        return new PublicationPayload(
            sourceType: 'ad_config',
            sourceId: $this->identifier($config->getKey()),
            channel: $channel,
            title: $title,
            body: $body,
            target: [
                'city_id' => $service->city_id,
                'type' => 'story',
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
     */
    public function publish(AdConfig $config, Service $service, ?User $actor = null): Publication
    {
        $payload = $this->payload($config, $service);
        $configUpdatedAt = $config->updated_at?->toIso8601String() ?? '';
        $key = hash('sha256', implode('|', [
            'ad_config',
            $this->identifier($config->getKey()),
            $configUpdatedAt,
            $payload->channel,
            $payload->title,
            $payload->body,
        ]));

        return $this->publications->publish($payload, $actor, $key);
    }

    /**
     * Publiziert alle Werbeeinstellungen eines Gottesdiensts.
     *
     * @return list<Publication>
     */
    public function publishForService(Service $service, ?User $actor = null): array
    {
        $publications = [];
        foreach ($service->adConfigs()->get() as $config) {
            if ($config instanceof AdConfig) {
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
