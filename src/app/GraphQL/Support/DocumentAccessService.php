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

namespace App\GraphQL\Support;

use App\GraphQL\Auth\GraphqlAuthContext;
use App\Models\DocumentArtifact;
use App\Models\OfferingSettlement;
use App\Models\Service;
use App\Services\OrganizationAccessService;
use Illuminate\Support\Facades\Gate;

/**
 * Prüft den aktuellen Dokumentzugriff für Personen und organisationsgebundene Dienstkonten.
 */
final class DocumentAccessService
{
    /**
     * Erzeugt den Dienst mit Organisationsgrenzen.
     */
    public function __construct(private readonly OrganizationAccessService $organizationAccess) {}

    /**
     * Prüft, ob ein Zugang ein Dokumentartefakt lesen darf.
     */
    public function canView(GraphqlAuthContext $auth, DocumentArtifact $artifact): bool
    {
        if ($auth->user !== null) {
            return Gate::forUser($auth->user)->allows('view', $artifact);
        }
        if ($auth->organization === null) {
            return false;
        }
        if (! $auth->organizationIsActive()) {
            return false;
        }
        $cityIds = $this->organizationAccess->accessibleCityIds($auth->organization);
        if ($cityIds === []) {
            return false;
        }
        $ownerType = $artifact->owner_type;
        $ownerId = $artifact->owner_id;
        if ($ownerType === null || $ownerId === null || $ownerId === '') {
            return false;
        }

        return match ($ownerType) {
            'city' => ctype_digit($ownerId) && in_array((int) $ownerId, $cityIds, true),
            'service' => $this->serviceInCities($ownerId, $cityIds),
            'offering_settlement' => $this->settlementServiceInCities($ownerId, $cityIds),
            'user' => false,
            default => false,
        };
    }

    /**
     * Prüft den Gemeindebezug eines Diensts für ein Dokumentartefakt.
     *
     * @param  list<int>  $cityIds  Erlaubte Gemeinden.
     */
    private function serviceInCities(string $serviceId, array $cityIds): bool
    {
        if (! ctype_digit($serviceId)) {
            return false;
        }
        $service = Service::withTrashed()->find((int) $serviceId);
        if (! $service instanceof Service) {
            return false;
        }
        $cityId = $service->city_id;

        return (is_int($cityId) || is_string($cityId))
            && in_array((int) $cityId, $cityIds, true);
    }

    /**
     * Prüft den Gemeindebezug einer Opferabrechnung für ein Dokumentartefakt.
     *
     * @param  list<int>  $cityIds  Erlaubte Gemeinden.
     */
    private function settlementServiceInCities(string $settlementId, array $cityIds): bool
    {
        if (! ctype_digit($settlementId)) {
            return false;
        }
        $settlement = OfferingSettlement::query()->with('service')->find((int) $settlementId);
        if (! $settlement instanceof OfferingSettlement) {
            return false;
        }
        $service = $settlement->service;
        if (! $service instanceof Service) {
            return false;
        }
        $cityId = $service->city_id;

        return (is_int($cityId) || is_string($cityId))
            && in_array((int) $cityId, $cityIds, true);
    }
}
