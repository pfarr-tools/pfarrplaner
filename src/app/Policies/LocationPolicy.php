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
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace App\Policies;

use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
use App\Services\RoleService;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Class LocationPolicy
 */
class LocationPolicy
{
    use HandlesAuthorization;

    /**
     * @return bool
     */
    public function index(User $user)
    {
        if ($user->hasRole(RoleService::ROLE_ADMIN)) {
            return true;
        }
        if ($user->can(RoleService::PERMISSION_LOCATION_EDIT) || $user->can(RoleService::PERMISSION_SERVICE_OFFERING)) {
            return true;
        }
        if (count($user->writableCities) > 0) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can view the location.
     *
     * @return mixed
     */
    public function view(User $user, Location $location)
    {
        return true;
    }

    /**
     * Determine whether the user can create locations.
     */
    public function create(User $user, ?City $city = null): bool
    {
        if ($city === null) {
            return count($user->writableCities) > 0;
        }

        return $user->writableCities->contains($city);
    }

    /**
     * Determine whether the user can update the location.
     *
     * @return mixed
     */
    public function update(User $user, Location $location)
    {
        $city = $location->city;
        if ($user->hasRole(RoleService::ROLE_ADMIN) && $city?->administeredBy($user) === true) {
            return true;
        }
        if ($user->can(RoleService::PERMISSION_CHURCH_EDIT) && $city !== null && $user->writableCities->contains($city)) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can delete the location.
     *
     * @return mixed
     */
    public function delete(User $user, Location $location)
    {
        $city = $location->city;
        if ($user->hasRole(RoleService::ROLE_ADMIN) && $city?->administeredBy($user) === true) {
            return true;
        }
        if ($user->can(RoleService::PERMISSION_CHURCH_EDIT) && $city !== null && $user->writableCities->contains($city)) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can restore the location.
     *
     * @return mixed
     */
    public function restore(User $user, Location $location)
    {
        $city = $location->city;
        if ($user->hasRole(RoleService::ROLE_ADMIN) && $city?->administeredBy($user) === true) {
            return true;
        }
        if ($user->can(RoleService::PERMISSION_CHURCH_EDIT) && $city !== null && $user->writableCities->contains($city)) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can permanently delete the location.
     *
     * @return mixed
     */
    public function forceDelete(User $user, Location $location)
    {
        $city = $location->city;
        if ($user->hasRole(RoleService::ROLE_ADMIN) && $city?->administeredBy($user) === true) {
            return true;
        }
        if ($user->can(RoleService::PERMISSION_CHURCH_EDIT) && $city !== null && $user->writableCities->contains($city)) {
            return true;
        }

        return false;
    }
}
