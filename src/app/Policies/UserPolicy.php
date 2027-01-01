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
 * Class UserPolicy
 */
class UserPolicy
{
    use HandlesAuthorization;

    /**
     * @return bool
     */
    public function index(User $user)
    {
        if ($user->hasRole(RoleService::ROLE_SUPER_ADMIN)) {
            return true;
        }
        if ($user->hasRole(RoleService::ROLE_ADMIN)) {
            return true;
        }
        if ($user->adminCities->count() > 0) {
            return true;
        }

        return $user->hasPermissionTo(RoleService::PERMISSION_USERS_LOCAL_LIST) || $user->hasPermissionTo(RoleService::PERMISSION_USERS_EDIT);
    }

    /**
     * Determine whether the user can view the model.
     *
     * @return mixed
     */
    public function view(User $user, User $model)
    {
        return $user->hasPermissionTo(RoleService::PERMISSION_USERS_EDIT);
    }

    /**
     * Determine whether the user can create models.
     *
     * @return mixed
     */
    public function create(User $user)
    {
        if (count($user->adminCities) > 0) {
            return true;
        }

        return $user->hasPermissionTo(RoleService::PERMISSION_USERS_EDIT);
    }

    /**
     * Determine whether the user can update the model.
     *
     * @return mixed
     */
    public function update(User $user, User $model)
    {
        if ($model->hasRole(RoleService::ROLE_SUPER_ADMIN)) {
            return false;
        }
        if ($user->id === $model->id) {
            return true;
        }
        if ($user->hasRole(RoleService::ROLE_ADMIN)) {
            return true;
        }
        if (count($user->adminCities->intersect($model->cities)) > 0) {
            return true;
        }
        if ($user->hasPermissionTo(RoleService::PERMISSION_USERS_EDIT)) {
            foreach ($model->homeCities as $city) {
                if ($city->administeredBy($user)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Determine whether the user can delete the model.
     *
     * @return mixed
     */
    public function delete(User $user, User $model)
    {
        if ($model->hasRole(RoleService::ROLE_SUPER_ADMIN)) {
            return false;
        }
        if ($user->hasRole(RoleService::ROLE_ADMIN) || $user->hasPermissionTo(RoleService::PERMISSION_USERS_EDIT)) {
            foreach ($model->homeCities as $city) {
                if ($city->administeredBy($user)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Determine whether the user can restore the model.
     *
     * @return mixed
     */
    public function restore(User $user, User $model)
    {
        return $user->hasPermissionTo(RoleService::PERMISSION_USERS_EDIT);
    }

    /**
     * Determine whether the user can permanently delete the model.
     *
     * @return mixed
     */
    public function forceDelete(User $user, User $model)
    {
        return $user->hasPermissionTo(RoleService::PERMISSION_USERS_EDIT);
    }

    /**
     * Determine whether the user can choose another user to merge the two
     *
     * @return mixed
     */
    public function join(User $user, User $model)
    {
        if ($user->hasRole(RoleService::ROLE_ADMIN)) {
            return true;
        }
        if ($user->hasPermissionTo(RoleService::PERMISSION_USERS_EDIT)) {
            return true;
        }
    }

    /**
     * Determine whether the user can search for duplicate person entries.
     */
    public function findDuplicates(User $user): bool
    {
        return $user->hasPermissionTo(RoleService::PERMISSION_DUPLICATE_USERS_MANAGE);
    }

    /**
     * Determine whether the user can batch-merge duplicate person entries.
     */
    public function fixDuplicates(User $user): bool
    {
        return $user->hasPermissionTo(RoleService::PERMISSION_DUPLICATE_USERS_MANAGE);
    }

    /**
     * Determine whether the user can merge another user into a third one.
     * Requires (super)admin or local admin of at least one city the subject user belongs to.
     */
    public function merge(User $user, User $model): bool
    {
        if ($model->hasRole(RoleService::ROLE_SUPER_ADMIN)) {
            return false;
        }
        if ($user->hasRole(RoleService::ROLE_ADMIN)) {
            return true;
        }

        return $user->adminCities->intersect($model->cities)->isNotEmpty()
            || $user->adminCities->intersect($model->homeCities)->isNotEmpty();
    }

    /**
     * Erlaubt Administratoren, einen anderen Benutzer zu impersonieren, sofern dieser kein Super-Administrator ist.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  User  $model  Zu impersonierender Benutzer
     * @return bool true bei Administratorrolle und zulässigem Zielkonto
     */
    public function impersonate(User $user, User $model): bool
    {
        if ($model->hasRole(RoleService::ROLE_SUPER_ADMIN)) {
            return false;
        }

        return $user->hasRole(RoleService::ROLE_ADMIN);
    }

    /**
     * Prüft, ob der Benutzer die Rolle „Super-Administrator:in“ vergeben oder entziehen darf.
     *
     * @param  User  $user  Anfragender Benutzer.
     * @return bool true für Super-Administratoren.
     */
    public function manageSuperAdminRole(User $user): bool
    {
        return $user->hasRole(RoleService::ROLE_SUPER_ADMIN);
    }

    /**
     * Prüft, ob der Benutzer die globale Rolle „Administrator:in“ vergeben oder entziehen darf.
     *
     * @param  User  $user  Anfragender Benutzer.
     * @return bool true für Super-Administratoren ohne zusätzliche Administratorrolle.
     */
    public function manageAdminRole(User $user): bool
    {
        return $user->hasRole(RoleService::ROLE_SUPER_ADMIN) && ! $user->hasRole(RoleService::ROLE_ADMIN);
    }

    /**
     * Prüft, ob der Benutzer eine Person in der angegebenen Gemeinde aktivieren darf.
     *
     * @param  User  $user  Anfragender Benutzer.
     * @param  City  $city  Gemeinde, für die eine Person freigeschaltet werden soll.
     * @return bool true bei administrativer Zuständigkeit für die Gemeinde.
     */
    public function activateInCity(User $user, City $city): bool
    {
        return $user->hasRole(RoleService::ROLE_ADMIN) || $city->administeredBy($user);
    }

    /**
     * Prüft, ob der Benutzer Wartungspatches ausführen darf.
     *
     * @param  User  $user  Anfragender Benutzer.
     * @return bool true bei der Capability `wartungspatches-ausfuehren`.
     */
    public function runMaintenancePatch(User $user): bool
    {
        return $user->hasPermissionTo(RoleService::PERMISSION_MAINTENANCE_PATCH);
    }

    /**
     * Prüft, ob der Benutzer die Zwei-Faktor-Wiederherstellungshistorie eines anderen Kontos sehen darf.
     *
     * @param  User  $user  Anfragender Benutzer.
     * @param  User  $model  Zielkonto.
     * @return bool true für Super-Administratoren bei einem anderen Zielkonto.
     */
    public function viewRecoveryHistory(User $user, User $model): bool
    {
        return $user->hasRole(RoleService::ROLE_SUPER_ADMIN) && $user->getKey() !== $model->getKey();
    }

    /** Permit a Super-Admin to recover another account's two-factor access. */
    public function recoverTwoFactor(User $user, User $model): bool
    {
        return $user->hasRole(RoleService::ROLE_SUPER_ADMIN)
            && $user->getKey() !== $model->getKey();
    }

    /** Permit Super-Admins to manage security controls on another non-Super-Admin account. */
    public function manageAccount(User $user, User $model): bool
    {
        return $user->hasRole(RoleService::ROLE_SUPER_ADMIN)
            && $user->getKey() !== $model->getKey()
            && ! $model->hasRole(RoleService::ROLE_SUPER_ADMIN);
    }

    /**
     * Determine whether the user can merge this user into another one
     *
     * @return mixed
     */
    public function doJoin(User $user, User $model)
    {
        return true;
    }

    /**
     * Determine whether the user may edit another user's absences.
     *
     * @return bool Whether absence editing is allowed.
     */
    public function editAbsences(User $user, User $model): bool
    {
        if ($user->id == $model->id) {
            return true;
        }
        if ($user->hasPermissionTo(RoleService::PERMISSION_LEAVE_EDIT_OTHERS) || ($user->hasRole(RoleService::ROLE_ADMIN))) {
            if (! $model->isPastor) {
                if (count($user->writableCities->intersect($model->homeCities)) > 0) {
                    return true;
                }
            }
        }

        return false;
    }
}
