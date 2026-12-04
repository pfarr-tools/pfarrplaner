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
use App\Models\ServiceGroup;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Regelt den Zugriff auf Gottesdienstgruppen; alle angemeldeten Benutzer dürfen sie uneingeschränkt verwalten.
 *
 * Es gibt keine rollen- oder stadtbezogenen Einschränkungen.
 */
class ServiceGroupPolicy
{
    use HandlesAuthorization;

    /**
     * Erlaubt allen Benutzern das Auflisten der Gottesdienstgruppen.
     *
     * @param  User  $user  Anfragender Benutzer
     * @return bool Immer true
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Erlaubt allen Benutzern den Zugriff auf die Übersicht der Gottesdienstgruppen.
     *
     * @param  User  $user  Anfragender Benutzer
     * @return bool Immer true
     */
    public function index(User $user): bool
    {
        return true;
    }

    /**
     * Erlaubt allen Benutzern das Anlegen einer Gottesdienstgruppe.
     *
     * @param  User  $user  Anfragender Benutzer
     * @return bool Immer true
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Erlaubt allen Benutzern das Ändern einer Gottesdienstgruppe.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  ServiceGroup  $serviceGroup  Zu ändernde Gottesdienstgruppe
     * @return bool Immer true
     */
    public function update(User $user, ServiceGroup $serviceGroup): bool
    {
        return true;
    }

    /**
     * Erlaubt allen Benutzern das Löschen einer Gottesdienstgruppe.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  ServiceGroup  $serviceGroup  Zu löschende Gottesdienstgruppe
     * @return bool Immer true
     */
    public function delete(User $user, ServiceGroup $serviceGroup): bool
    {
        return true;
    }
}
