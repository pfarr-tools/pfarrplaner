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

namespace App\Publications\Adapters;

use App\Integrations\CommuniApp\CommuniAppIntegration;
use App\Models\Places\City;
use App\Models\Publication;
use App\Publications\Contracts\PublicationAdapter;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Delivery-Adapter für CommuniApp auf Basis der bestehenden Integration.
 */
class CommuniAppPublicationAdapter implements PublicationAdapter
{
    /**
     * Zustellt eine freigegebene Publikation an die CommuniApp der Zielgemeinde.
     */
    public function deliver(Publication $publication): ?string
    {
        $city = $this->city($publication);
        if (! CommuniAppIntegration::isActive($city)) {
            throw new RuntimeException('CommuniApp ist für die Zielgemeinde nicht aktiv.');
        }
        $integration = $this->integrationForCity($city);
        $data = $this->eventData($publication, $city);
        $response = $integration->publishEventData($data);
        $body = (string) $response->getBody();
        $decoded = $body !== '' ? json_decode($body, true) : null;
        if (is_array($decoded) && isset($decoded['id']) && is_scalar($decoded['id'])) {
            return (string) $decoded['id'];
        }

        return null;
    }

    /**
     * Nimmt eine zugestellte Publikation wieder aus CommuniApp zurück.
     */
    public function withdraw(Publication $publication): void
    {
        if ($publication->external_id === null || $publication->external_id === '') {
            return;
        }
        $city = $this->city($publication);
        $this->integrationForCity($city)->deleteEvent($publication->external_id);
    }

    /**
     * Löst die CommuniApp-Integration für eine Gemeinde auf.
     */
    protected function integrationForCity(City $city): CommuniAppIntegration
    {
        return CommuniAppIntegration::get($city);
    }

    /**
     * Ermittelt die Zielgemeinde aus Payload und Metadaten.
     */
    private function city(Publication $publication): City
    {
        $payload = $publication->payload;
        $cityId = is_array($payload['target'] ?? null) ? ($payload['target']['city_id'] ?? null) : null;
        if (! is_int($cityId) && ! is_string($cityId)) {
            throw new RuntimeException('Publikation enthält keine Zielgemeinde.');
        }
        $city = City::query()->find($cityId);
        if (! $city instanceof City) {
            throw new RuntimeException('Zielgemeinde der Publikation ist ungültig.');
        }

        return $city;
    }

    /**
     * Übersetzt den kanalneutralen Payload in die CommuniApp-Struktur.
     *
     * @return array<string, mixed>
     */
    private function eventData(Publication $publication, City $city): array
    {
        $payload = $publication->payload;
        $metadata = is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [];
        $startValue = $metadata['starts_at'] ?? null;
        $start = is_string($startValue)
            ? CarbonImmutable::parse($startValue)->setTimezone('Europe/Berlin')
            : CarbonImmutable::now('Europe/Berlin');

        return [
            'dateTime' => $start->format('Y-m-d H:i:s'),
            'isOfficial' => true,
            'group' => $city->communiapp_default_group_id,
            'title' => is_string($payload['title'] ?? null) ? $payload['title'] : '',
            'location' => is_string($metadata['location'] ?? null) ? $metadata['location'] : '',
            'description' => is_string($payload['body'] ?? null) ? $payload['body'] : '',
        ];
    }
}
