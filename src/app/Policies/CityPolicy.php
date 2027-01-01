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

use App\Models\People\User;
use App\Models\Places\City;
use App\Services\RoleService;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Class CityPolicy
 */
class CityPolicy
{
    use HandlesAuthorization;

    /**
     * @return bool
     */
    public function index(User $user)
    {
        if ($user->isAdmin || $user->isLocalAdmin) {
            return true;
        }
        if ($user->can(RoleService::PERMISSION_LOCATION_EDIT)) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can view the city.
     *
     * @return mixed
     */
    public function view(User $user, City $city)
    {
        return true;
    }

    /**
     * Determine whether the user can view any city.
     *
     * @return mixed
     */
    public function viewAny(User $user)
    {
        return true;
    }

    /**
     * Determine whether the user can create cities.
     *
     * @return mixed
     */
    public function create(User $user)
    {
        return $user->isAdmin;
    }

    /**
     * Determine whether the user can update the city.
     *
     * @return mixed
     */
    public function update(User $user, City $city)
    {
        if (($user->can(RoleService::PERMISSION_SERVICE_OFFERING) || $user->can(RoleService::PERMISSION_LOCATION_EDIT)) && $user->writableCities->contains(
            $city
        )) {
            return true;
        }
        if (($user->isAdmin || $user->isLocalAdmin) && $user->adminCities->contains($city)) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can delete the city.
     *
     * @return mixed
     */
    public function delete(User $user, City $city)
    {
        return $user->hasRole(RoleService::ROLE_SUPER_ADMIN);
    }

    /**
     * Determine whether the user can restore the city.
     *
     * @return mixed
     */
    public function restore(User $user, City $city)
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the city.
     *
     * @return mixed
     */
    public function forceDelete(User $user, City $city)
    {
        return false;
    }
}
