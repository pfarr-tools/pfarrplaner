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
use App\Models\Rites\Baptism;
use App\Services\RoleService;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Regelt den Zugriff auf Taufen über die Berechtigung gd-bearbeiten und die beschreibbaren Städte.
 *
 * Taufen ohne Stadtzuordnung dürfen von allen Benutzern mit gd-bearbeiten angelegt werden.
 */
class BaptismPolicy
{
    use HandlesAuthorization;

    /**
     * Erlaubt den Zugriff auf die Taufübersicht genau dann, wenn auch neue Taufen angelegt werden dürfen.
     *
     * @param  User  $user  Anfragender Benutzer
     * @return bool Ergebnis der create-Berechtigung
     */
    public function index(User $user): bool
    {
        return $this->create($user);
    }

    /**
     * Prüft, ob die Stadt der Taufe zu den beschreibbaren Städten des Benutzers gehört.
     *
     * @param  User  $user  Zu prüfender Benutzer
     * @param  Baptism  $baptism  Taufe, deren Stadtzuordnung geprüft wird
     * @return bool true bei passender beschreibbarer Stadt
     */
    protected function hasCityPermission(User $user, Baptism $baptism): bool
    {
        return $user->writableCities->pluck('id')->contains($baptism->city_id);
    }

    /**
     * Prüft die Grundberechtigung gd-bearbeiten und gegebenenfalls die Stadtzuordnung der Taufe.
     *
     * Ohne Taufe genügt die Grundberechtigung; mit Taufe muss zusätzlich ihre Stadt beschreibbar sein.
     *
     * @param  User  $user  Zu prüfender Benutzer
     * @param  Baptism|null  $baptism  Taufe oder null für eine neue Taufe
     * @return bool true, wenn der Benutzer die Taufe ändern darf
     */
    protected function mayChange(User $user, ?Baptism $baptism = null): bool
    {
        if (! $user->hasPermissionTo(RoleService::PERMISSION_SERVICE_EDIT)) {
            return false;
        }
        if ($baptism === null) {
            return true;
        }

        return $this->hasCityPermission($user, $baptism);
    }

    /**
     * Erlaubt das Anlegen einer Taufe für alle Benutzer mit der Berechtigung gd-bearbeiten.
     *
     * @param  User  $user  Anfragender Benutzer
     * @return bool true bei vorhandener Berechtigung
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo(RoleService::PERMISSION_SERVICE_EDIT);
    }

    /**
     * Erlaubt das Ändern einer Taufe bei passender Stadt oder bei einer noch nicht zugeordneten Taufe.
     *
     * Taufen ohne Stadt dürfen von allen Benutzern mit gd-bearbeiten bearbeitet werden.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Baptism|null  $baptism  Zu ändernde Taufe oder null
     * @return bool true, wenn Änderungen erlaubt sind
     */
    public function update(User $user, ?Baptism $baptism = null): bool
    {
        return $this->mayChange($user, $baptism) || ($baptism !== null && $baptism->city_id === null && $this->create($user));
    }

    /**
     * Erlaubt das Löschen einer Taufe unter denselben Bedingungen wie das Ändern.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Baptism|null  $baptism  Zu löschende Taufe oder null
     * @return bool Ergebnis der update-Berechtigung
     */
    public function delete(User $user, ?Baptism $baptism = null): bool
    {
        return $this->update($user, $baptism);
    }

    /**
     * Erlaubt das Wiederherstellen einer gelöschten Taufe unter denselben Bedingungen wie das Löschen.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Baptism  $baptism  Wiederherzustellende Taufe
     * @return bool Ergebnis der delete-Berechtigung
     */
    public function restore(User $user, Baptism $baptism): bool
    {
        return $this->delete($user, $baptism);
    }

    /**
     * Erlaubt das endgültige Löschen einer Taufe unter denselben Bedingungen wie das Löschen.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Baptism  $baptism  Endgültig zu löschende Taufe
     * @return bool Ergebnis der delete-Berechtigung
     */
    public function forceDelete(User $user, Baptism $baptism): bool
    {
        return $this->delete($user, $baptism);
    }
}
