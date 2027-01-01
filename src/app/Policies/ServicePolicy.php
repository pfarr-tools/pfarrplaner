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
use App\Models\Service;
use App\Services\RoleService;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Class ServicePolicy
 */
class ServicePolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user may list services.
     *
     * @param  User  $user  User requesting access.
     * @return bool Whether access is granted.
     */
    public function index(User $user)
    {
        return $user->hasPermissionTo(RoleService::PERMISSION_SERVICE_EDIT);
    }

    /**
     * Determine whether the user may view any services.
     *
     * @param  User  $user  User requesting access.
     * @return bool Whether access is granted.
     */
    public function viewAny(User $user)
    {
        return $user->hasPermissionTo(RoleService::PERMISSION_SERVICE_EDIT);
    }

    /**
     * Determine whether the user can view the service.
     *
     * @return mixed
     */
    public function view(User $user, Service $service)
    {
        return true;
    }

    /**
     * Determine whether the user can create services.
     *
     * @return mixed
     */
    public function create(User $user)
    {
        return $user->hasPermissionTo(RoleService::PERMISSION_SERVICE_EDIT);
    }

    /**
     * Determine whether the user can update the service.
     *
     * @return mixed
     */
    public function update(User $user, Service $service)
    {
        if ($service->is_template) {
            return $user->hasPermissionTo(RoleService::PERMISSION_SERVICE_EDIT);
        }
        $service->loadMissing('pastors');
        if ($service->pastors->contains($user)) {
            return true;
        }
        if ($user->hasRole(RoleService::ROLE_ADMIN) && $this->hasCityPermission($user, $service)) {
            return true;
        }
        if ($user->hasPermissionTo(RoleService::PERMISSION_SERVICE_EDIT) && $this->hasCityPermission($user, $service)) {
            return true;
        }

        if ($service->city !== null && $user->isCurrentlyPoolmasterForCity($service->city)) {
            return true;
        }

        return false;
    }

    /**
     * Prüft, ob die Person den Gottesdienst selbst übernehmen darf.
     *
     * @param  User  $user  Zu prüfende Person.
     * @param  Service  $service  Gottesdienst.
     * @return bool Ob die Zuweisung erlaubt ist.
     */
    public function selfAssign(User $user, Service $service): bool
    {
        return $this->update($user, $service) === true || $this->claimPredicant($user, $service);
    }

    /**
     * Prüft, ob die Person zur Übernahme offener Predigeranfragen berechtigt ist.
     *
     * @param  User  $user  Zu prüfende Person.
     * @return bool true für Prädikant:innen, Gottesdienstbearbeiter:innen und Pfarrer:innen.
     */
    public function hasPredicantClaimRole(User $user): bool
    {
        return $user->hasAnyRole([
            RoleService::ROLE_PREDICANT,
            RoleService::ROLE_WORSHIP_EDITOR,
            RoleService::ROLE_PASTOR,
        ]);
    }

    /**
     * Prüft, ob eine Predigeranfrage zum aktuellen Zeitpunkt offen ist.
     *
     * @param  Service  $service  Zu prüfender Gottesdienst.
     * @return bool true für heute oder künftige Gottesdienste ohne zugewiesene Pfarrer:in.
     */
    public function isPredicantClaimOpen(Service $service): bool
    {
        $hasPastors = $service->relationLoaded('pastors')
            ? $service->pastors->isNotEmpty()
            : $service->pastors()->exists();

        return $service->need_predicant === true
            && ! $hasPastors
            && ($service->date?->isToday() === true || $service->date?->isFuture() === true);
    }

    /**
     * Prüft, ob der Gottesdienst im Sichtbereich der Person liegt.
     *
     * @param  User  $user  Zu prüfende Person.
     * @param  Service  $service  Zu prüfender Gottesdienst.
     * @return bool true, wenn die Gemeinde für die Person sichtbar ist.
     */
    public function isPredicantClaimVisibleTo(User $user, Service $service): bool
    {
        return Service::query()
            ->whereKey($service->getKey())
            ->inCities($user->visibleCities()->pluck('cities.id'))
            ->exists();
    }

    /**
     * Prüft, ob die Person als Prediger:in eingetragen werden darf.
     *
     * @param  User  $user  Zu prüfende Person.
     * @param  Service  $service  Gottesdienst.
     * @return bool Ob die Eintragung erlaubt ist.
     */
    public function claimPredicant(User $user, Service $service): bool
    {
        return $this->hasPredicantClaimRole($user)
            && $this->isPredicantClaimOpen($service)
            && $this->isPredicantClaimVisibleTo($user, $service);
    }

    /**
     * Determine whether the user may write services for the service's city.
     *
     * @param  User  $user  User requesting access.
     * @param  Service  $service  Service whose city is checked.
     * @return bool Whether access is granted.
     */
    protected function hasCityPermission(User $user, Service $service): bool
    {
        return $user->writableCities->pluck('id')->contains($service->city_id);
    }

    /**
     * Determine whether the user can delete the service.
     *
     * @return mixed
     */
    public function delete(User $user, Service $service)
    {
        return $this->update($user, $service);
    }

    /**
     * Determine whether the user can restore the service.
     *
     * @return mixed
     */
    public function restore(User $user, Service $service)
    {
        return $this->delete($user, $service);
    }

    /**
     * Determine whether the user can permanently delete the service.
     *
     * @return mixed
     */
    public function forceDelete(User $user, Service $service)
    {
        return $this->delete($user, $service);
    }
}
