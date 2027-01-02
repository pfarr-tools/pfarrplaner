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

namespace App\Services;

use App\Models\Location;
use App\Models\Organization;
use App\Models\People\User;
use App\Models\Places\City;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Bestimmt Organisations-, Gemeinde- und Ortsgrenzen für Betrieb und externe Read-API.
 *
 * Alle Entscheidungen werden aus dem aktuellen Datenbankstand und datierten
 * Zuordnungen getroffen, damit Rechteentzug sofort wirkt.
 */
final class OrganizationAccessService
{
    /**
     * Prüft, ob eine Organisation zum Stichtag gültig ist.
     */
    public function isActive(Organization $organization, ?CarbonInterface $at = null): bool
    {
        $day = ($at ?? now('Europe/Berlin'))->toDateString();
        $row = DB::table('organizations')
            ->where('id', $organization->getKey())
            ->first(['valid_from', 'valid_to']);
        if ($row === null) {
            return false;
        }
        $validFrom = $row->valid_from;
        $validTo = $row->valid_to;
        if (is_string($validFrom) && $validFrom !== '' && $validFrom > $day) {
            return false;
        }

        return ! (is_string($validTo) && $validTo !== '' && $validTo < $day);
    }

    /**
     * Liefert die Legacy-Gemeinden einer Organisation samt aktiver Nachfolger-/Mitgliedsorganisationen.
     *
     * @return list<int>
     */
    public function accessibleCityIds(Organization $organization): array
    {
        $today = now('Europe/Berlin')->toDateString();
        $organizationRows = DB::table('organizations')->get(['id', 'legacy_city_id', 'valid_from', 'valid_to']);
        $relations = DB::table('organization_relations')
            ->where('valid_from', '<=', $today)
            ->where(static function (QueryBuilder $query) use ($today): void {
                $query->whereNull('valid_to')->orWhere('valid_to', '>=', $today);
            })
            ->get(['parent_organization_id', 'child_organization_id']);

        $children = [];
        foreach ($relations as $relation) {
            $parent = $relation->parent_organization_id;
            $child = $relation->child_organization_id;
            if ((! is_int($parent) && ! is_string($parent)) || (! is_int($child) && ! is_string($child))) {
                continue;
            }
            $children[(int) $parent][] = (int) $child;
        }

        $orgData = [];
        foreach ($organizationRows as $row) {
            $id = $row->id;
            if (! is_int($id) && ! is_string($id)) {
                continue;
            }
            $validFrom = $row->valid_from;
            $validTo = $row->valid_to;
            $active = ! (is_string($validFrom) && $validFrom !== '' && $validFrom > $today)
                && ! (is_string($validTo) && $validTo !== '' && $validTo < $today);
            $legacy = $row->legacy_city_id;
            $orgData[(int) $id] = [
                'active' => $active,
                'legacy_city_id' => is_int($legacy) || is_string($legacy) ? (int) $legacy : null,
            ];
        }

        $key = $organization->getKey();
        if (! is_int($key) && ! is_string($key)) {
            return [];
        }
        $rootId = (int) $key;
        $visited = [];
        $queue = [$rootId];
        $cityIds = [];
        while ($queue !== []) {
            $current = array_shift($queue);
            if (! is_int($current) || isset($visited[$current])) {
                continue;
            }
            $visited[$current] = true;
            $data = $orgData[$current] ?? null;
            if (! is_array($data) || $data['active'] !== true) {
                continue;
            }
            if ($data['legacy_city_id'] !== null) {
                $cityIds[$data['legacy_city_id']] = true;
            }
            foreach ($children[$current] ?? [] as $childId) {
                if (! isset($visited[$childId])) {
                    $queue[] = $childId;
                }
            }
        }

        $result = array_keys($cityIds);
        sort($result);

        return array_map('intval', $result);
    }

    /**
     * Prüft, ob eine Person eine Organisation verwalten darf.
     */
    public function canAdminister(User $user, Organization $organization): bool
    {
        if ($user->isSuperAdmin === true) {
            return true;
        }
        $today = now('Europe/Berlin')->toDateString();
        $isOrganizationAdmin = DB::table('organization_user')
            ->where('organization_id', $organization->getKey())
            ->where('user_id', $user->getKey())
            ->where('role', 'admin')
            ->where('valid_from', '<=', $today)
            ->where(static function (QueryBuilder $query) use ($today): void {
                $query->whereNull('valid_to')->orWhere('valid_to', '>=', $today);
            })
            ->exists();
        if ($isOrganizationAdmin) {
            return true;
        }
        $cityId = $organization->legacy_city_id;
        if ($cityId === null) {
            return false;
        }
        $city = City::query()->find($cityId);
        if (! $city instanceof City) {
            return false;
        }
        if ($city->administeredBy($user)) {
            return true;
        }

        return $user->hasRole(RoleService::ROLE_ADMIN)
            && $user->cities()->where('cities.id', $city->getKey())->exists();
    }

    /**
     * Prüft, ob eine Person eine Organisation lesen darf.
     */
    public function canView(User $user, Organization $organization): bool
    {
        if ($user->isSuperAdmin === true || $user->isAdmin === true) {
            return true;
        }
        if ($this->canAdminister($user, $organization)) {
            return true;
        }
        $today = now('Europe/Berlin')->toDateString();
        $isMember = DB::table('organization_user')
            ->where('organization_id', $organization->getKey())
            ->where('user_id', $user->getKey())
            ->where('valid_from', '<=', $today)
            ->where(static function (QueryBuilder $query) use ($today): void {
                $query->whereNull('valid_to')->orWhere('valid_to', '>=', $today);
            })
            ->exists();
        if ($isMember) {
            return true;
        }
        $cityIds = $this->accessibleCityIds($organization);

        return $cityIds !== []
            && $user->cities()->whereIn('cities.id', $cityIds)->exists();
    }

    /**
     * Liefert die Gemeinden, auf die eine Person fachlich zugreifen darf.
     *
     * @return list<int>
     */
    public function accessibleCityIdsForUser(User $user): array
    {
        if ($user->isSuperAdmin === true || $user->isAdmin === true) {
            $ids = [];
            foreach (City::query()->pluck('id') as $id) {
                if (is_int($id) || is_string($id)) {
                    $ids[(int) $id] = true;
                }
            }
            $result = array_keys($ids);
            sort($result);

            return $result;
        }
        $ids = [];
        foreach ($user->cities()->pluck('cities.id') as $id) {
            if (is_int($id) || is_string($id)) {
                $ids[(int) $id] = true;
            }
        }
        $today = now('Europe/Berlin')->toDateString();
        $organizationIds = DB::table('organization_user')
            ->where('user_id', $user->getKey())
            ->where('valid_from', '<=', $today)
            ->where(static function (QueryBuilder $query) use ($today): void {
                $query->whereNull('valid_to')->orWhere('valid_to', '>=', $today);
            })
            ->pluck('organization_id');
        foreach ($organizationIds as $organizationId) {
            if (! is_int($organizationId) && ! is_string($organizationId)) {
                continue;
            }
            $organization = Organization::query()->find($organizationId);
            if (! $organization instanceof Organization) {
                continue;
            }
            foreach ($this->accessibleCityIds($organization) as $cityId) {
                $ids[$cityId] = true;
            }
        }
        $result = array_keys($ids);
        sort($result);

        return array_map('intval', $result);
    }

    /**
     * Prüft, ob eine Person einen Ort sehen darf.
     */
    public function canViewPlace(User $user, Location $location): bool
    {
        $cityId = $location->city_id;
        if (! is_int($cityId) && ! is_string($cityId)) {
            return false;
        }

        return in_array((int) $cityId, $this->accessibleCityIdsForUser($user), true);
    }
}
