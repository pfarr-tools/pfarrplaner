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

namespace App\GraphQL\Auth;

use App\Calendar\Contracts\CalendarAccessEvaluator;
use App\Calendar\Data\CalendarAccessContext;
use App\Models\Calendar\CalendarEntry;
use App\Models\Location;
use App\Models\Organization;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\OrganizationAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Bildet die Schnittmenge aus Kontorechten, Scopes, Organisationsgrenzen und fachlicher Autorisierung.
 */
final class GraphqlAuthorizationService
{
    /**
     * Erzeugt den Autorisierungsdienst mit Kalender- und Organisationsgrenzen.
     */
    public function __construct(
        private readonly CalendarAccessEvaluator $calendarAccess,
        private readonly OrganizationAccessService $organizationAccess,
    ) {}

    /**
     * Erzeugt den requestgebundenen Kalender-Zugriffskontext aus dem GraphQL-Zugang.
     */
    public function calendarContext(GraphqlAuthContext $auth): CalendarAccessContext
    {
        if ($auth->user !== null) {
            return $this->calendarAccess->forUser($auth->user);
        }
        if ($auth->organization !== null) {
            return new CalendarAccessContext(
                authenticated: true,
                isAdmin: false,
                userId: null,
                cityIds: $this->organizationAccess->accessibleCityIds($auth->organization),
                roles: [],
                viewableAbsenceUserIds: [],
            );
        }

        return CalendarAccessContext::guest();
    }

    /**
     * Prüft die Sichtbarkeit eines Kalendereintrags einschließlich Organisationsgrenzen.
     */
    public function canViewCalendarEntry(
        GraphqlAuthContext $auth,
        CalendarEntry $entry,
        CalendarAccessContext $context,
        ?GraphqlRequestContext $requestContext = null,
    ): bool {
        if (! $this->calendarAccess->canView($entry, $context)) {
            return false;
        }
        if (! $auth->isServiceAccount() || $auth->organization === null) {
            return true;
        }
        $allowedCities = $requestContext instanceof GraphqlRequestContext
            ? $this->accessibleCityIdsForContext($requestContext)
            : $this->organizationAccess->accessibleCityIds($auth->organization);
        if ($allowedCities === []) {
            return false;
        }
        $entryCities = [];
        foreach ($entry->cities as $city) {
            $cityId = $city->getKey();
            if (is_int($cityId) || is_string($cityId)) {
                $entryCities[] = (int) $cityId;
            }
        }

        return array_intersect($entryCities, $allowedCities) !== [];
    }

    /**
     * Schneidet einen angefragten Gemeindefilter mit dem organisationsgebundenen Geltungsbereich.
     *
     * @param  list<int|string>|null  $requested  Vom Client angeforderte Gemeinde-IDs.
     * @return list<int>|null Effektive Gemeinde-IDs; leere Liste bedeutet keine Treffer.
     */
    public function effectiveCityFilter(GraphqlAuthContext $auth, ?array $requested): ?array
    {
        if (! $auth->isServiceAccount() || $auth->organization === null) {
            if ($requested === null) {
                return null;
            }
            $ids = [];
            foreach ($requested as $id) {
                if (is_int($id) || is_string($id)) {
                    $ids[] = (int) $id;
                }
            }

            return array_values(array_unique($ids));
        }
        $allowed = $this->organizationAccess->accessibleCityIds($auth->organization);
        if ($requested === null) {
            return $allowed;
        }
        $intersection = [];
        foreach ($requested as $id) {
            if ((is_int($id) || is_string($id)) && in_array((int) $id, $allowed, true)) {
                $intersection[] = (int) $id;
            }
        }

        return array_values(array_unique($intersection));
    }

    /**
     * Prüft die Sichtbarkeit eines Gottesdiensts einschließlich Organisationsgrenzen.
     */
    public function canViewService(
        GraphqlAuthContext $auth,
        Service $service,
        ?GraphqlRequestContext $requestContext = null,
    ): bool {
        if (! $auth->isServiceAccount() || $auth->organization === null) {
            return true;
        }
        $allowedCities = $requestContext instanceof GraphqlRequestContext
            ? $this->accessibleCityIdsForContext($requestContext)
            : $this->organizationAccess->accessibleCityIds($auth->organization);
        $cityId = $service->city_id;

        return (is_int($cityId) || is_string($cityId))
            && in_array((int) $cityId, $allowedCities, true);
    }

    /**
     * Liefert die zugänglichen Gemeinden eines Zugangs request-isoliert gecacht.
     *
     * @return list<int>
     */
    public function accessibleCityIdsForContext(GraphqlRequestContext $context): array
    {
        $cached = $context->cached('authorization.accessible_city_ids');
        if (is_array($cached)) {
            $result = [];
            foreach ($cached as $id) {
                if (is_int($id) || is_string($id)) {
                    $result[] = (int) $id;
                }
            }

            return $result;
        }
        if ($context->auth->user !== null) {
            $ids = $this->organizationAccess->accessibleCityIdsForUser($context->auth->user);
        } elseif ($context->auth->organization !== null) {
            $ids = $this->organizationAccess->accessibleCityIds($context->auth->organization);
        } else {
            $ids = [];
        }
        $context->remember('authorization.accessible_city_ids', $ids);

        return $ids;
    }

    /**
     * Prüft, ob eine Person innerhalb des eigenen Orts- beziehungsweise Organisationsbereichs sichtbar ist.
     */
    public function canViewPersonForContext(GraphqlRequestContext $context, User $person): bool
    {
        $personKey = $person->getKey();
        $personKeyText = is_int($personKey) || is_string($personKey) ? (string) $personKey : '';
        $cacheKey = 'authorization.person.'.$personKeyText;
        $cached = $context->cached($cacheKey);
        if (is_bool($cached)) {
            return $cached;
        }
        $viewer = $context->auth->user;
        if ($viewer instanceof User) {
            $viewerKey = $viewer->getKey();
            $viewerKeyText = is_int($viewerKey) || is_string($viewerKey) ? (string) $viewerKey : '';
            if ($viewer->isAdmin === true
                || $viewer->isSuperAdmin === true
                || ($viewerKeyText !== '' && $viewerKeyText === $personKeyText)) {
                $context->remember($cacheKey, true);

                return true;
            }
        }
        $allowedCities = $this->accessibleCityIdsForContext($context);
        if ($allowedCities === []) {
            $context->remember($cacheKey, false);

            return false;
        }
        $personCities = [];
        if ($person->relationLoaded('cities')) {
            $cities = $person->getRelation('cities');
            if (is_iterable($cities)) {
                foreach ($cities as $city) {
                    $cityId = $city instanceof City ? $city->getKey() : null;
                    if (is_int($cityId) || is_string($cityId)) {
                        $personCities[] = (int) $cityId;
                    }
                }
            }
        } else {
            foreach ($person->cities()->pluck('cities.id') as $cityId) {
                if (is_int($cityId) || is_string($cityId)) {
                    $personCities[] = (int) $cityId;
                }
            }
        }
        $visible = array_intersect($personCities, $allowedCities) !== [];
        $context->remember($cacheKey, $visible);

        return $visible;
    }

    /**
     * Prüft die Ortsberechtigung mit request-isoliertem Batch-Cache.
     */
    public function canViewPlaceForContext(GraphqlRequestContext $context, Location $place): bool
    {
        if ($context->auth->user === null && $context->auth->organization === null) {
            return false;
        }
        $cityId = $place->city_id;

        return (is_int($cityId) || is_string($cityId))
            && in_array((int) $cityId, $this->accessibleCityIdsForContext($context), true);
    }

    /**
     * Prüft, ob ein Ort im Geltungsbereich eines Zugangs liegt.
     */
    public function canViewPlace(GraphqlAuthContext $auth, Location $place): bool
    {
        if ($auth->user !== null) {
            return $this->organizationAccess->canViewPlace($auth->user, $place);
        }
        if ($auth->organization === null) {
            return false;
        }
        $cityId = $place->city_id;

        return (is_int($cityId) || is_string($cityId))
            && in_array((int) $cityId, $this->organizationAccess->accessibleCityIds($auth->organization), true);
    }

    /**
     * Liefert die sichtbaren Organisations-IDs request-isoliert gecacht.
     *
     * @return list<int>
     */
    public function visibleOrganizationIdsForContext(GraphqlRequestContext $context): array
    {
        $cached = $context->cached('authorization.visible_organization_ids');
        if (is_array($cached)) {
            $result = [];
            foreach ($cached as $id) {
                if (is_int($id) || is_string($id)) {
                    $result[] = (int) $id;
                }
            }

            return $result;
        }
        $ids = [];
        foreach ($this->visibleOrganizationsQuery($context->auth)->pluck('id') as $id) {
            if (is_int($id) || is_string($id)) {
                $ids[] = (int) $id;
            }
        }
        $context->remember('authorization.visible_organization_ids', $ids);

        return $ids;
    }

    /**
     * Prüft die Organisationsberechtigung mit request-isoliertem Batch-Cache.
     */
    public function canViewOrganizationForContext(GraphqlRequestContext $context, Organization $organization): bool
    {
        $id = $organization->getKey();
        if (! is_int($id) && ! is_string($id)) {
            return false;
        }

        return in_array((int) $id, $this->visibleOrganizationIdsForContext($context), true);
    }

    /**
     * Prüft, ob eine Organisation im Geltungsbereich eines Zugangs liegt.
     */
    public function canViewOrganization(GraphqlAuthContext $auth, Organization $organization): bool
    {
        if ($auth->user !== null) {
            return $this->organizationAccess->canView($auth->user, $organization);
        }
        if ($auth->organization === null) {
            return false;
        }
        if ($auth->organization->getKey() === $organization->getKey()) {
            return true;
        }
        $cityId = $organization->legacy_city_id;

        return $cityId !== null
            && in_array((int) $cityId, $this->organizationAccess->accessibleCityIds($auth->organization), true);
    }

    /**
     * Liefert die sichtbaren Orts-IDs als Datenbankfilter.
     *
     * @return Builder<Location>
     */
    public function visiblePlacesQuery(GraphqlAuthContext $auth): Builder
    {
        $builder = Location::query()->with('city');
        if ($auth->user !== null) {
            $cityIds = $this->organizationAccess->accessibleCityIdsForUser($auth->user);
        } elseif ($auth->organization !== null) {
            $cityIds = $this->organizationAccess->accessibleCityIds($auth->organization);
        } else {
            $cityIds = [];
        }
        if ($cityIds === []) {
            return $builder->whereRaw('1 = 0');
        }

        return $builder->whereIn('city_id', $cityIds);
    }

    /**
     * Liefert die sichtbaren Organisationen als Datenbankfilter.
     *
     * @return Builder<Organization>
     */
    public function visibleOrganizationsQuery(GraphqlAuthContext $auth): Builder
    {
        $builder = Organization::query();
        if ($auth->user !== null && ($auth->user->isSuperAdmin || $auth->user->isAdmin)) {
            return $builder;
        }
        $ids = [];
        if ($auth->user !== null) {
            $today = now('Europe/Berlin')->toDateString();
            $memberIds = DB::table('organization_user')
                ->where('user_id', $auth->user->getKey())
                ->where('valid_from', '<=', $today)
                ->where(static function (QueryBuilder $query) use ($today): void {
                    $query->whereNull('valid_to')->orWhere('valid_to', '>=', $today);
                })
                ->pluck('organization_id');
            foreach ($memberIds as $id) {
                if (is_int($id) || is_string($id)) {
                    $ids[(int) $id] = true;
                }
            }
            $cityIds = $this->organizationAccess->accessibleCityIdsForUser($auth->user);
        } elseif ($auth->organization !== null) {
            $organizationId = $auth->organization->getKey();
            if (is_int($organizationId) || is_string($organizationId)) {
                $ids[(int) $organizationId] = true;
            }
            $cityIds = $this->organizationAccess->accessibleCityIds($auth->organization);
        } else {
            $cityIds = [];
        }
        if ($cityIds !== []) {
            foreach (Organization::query()->whereIn('legacy_city_id', $cityIds)->pluck('id') as $id) {
                if (is_int($id) || is_string($id)) {
                    $ids[(int) $id] = true;
                }
            }
        }
        if ($ids === []) {
            return $builder->whereRaw('1 = 0');
        }

        return $builder->whereIn('id', array_keys($ids));
    }

    /**
     * Liefert die sichtbaren Organisationen zu einer Liste von Gemeinden.
     *
     * @param  list<int|string>  $cityIds  Gemeinde-IDs.
     * @return Builder<Organization>
     */
    public function organizationsForCitiesQuery(array $cityIds): Builder
    {
        if ($cityIds === []) {
            return Organization::query()->whereRaw('1 = 0');
        }

        return Organization::query()->whereIn('legacy_city_id', $cityIds);
    }

    /**
     * Liefert alle Organisationen, gruppiert nach ihrer Legacy-Gemeinde.
     *
     * @return array<int, Organization>
     */
    public function organizationsByLegacyCity(GraphqlRequestContext $context): array
    {
        $cached = $context->cached('organizations_by_legacy_city');
        if (is_array($cached)) {
            $result = [];
            foreach ($cached as $key => $value) {
                if ($value instanceof Organization) {
                    $result[(int) $key] = $value;
                }
            }

            return $result;
        }
        $result = [];
        foreach (Organization::query()->get() as $organization) {
            $cityId = $organization->legacy_city_id;
            if ($cityId !== null) {
                $result[(int) $cityId] = $organization;
            }
        }
        $context->remember('organizations_by_legacy_city', $result);

        return $result;
    }

    /**
     * Liefert sämtliche Gemeinden namensbasiert für Ortsanzeigen.
     */
    public function cityNameForLocation(Location $location): string
    {
        if ($location->relationLoaded('city')) {
            $city = $location->getRelation('city');
            if ($city instanceof City) {
                return (string) $city->name;
            }
        }

        return '';
    }
}
