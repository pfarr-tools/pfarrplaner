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

use App\Models\Parish;
use App\Models\People\User;
use App\Models\Places\StreetRange;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Regelt den Zugriff auf Straßenbereiche über die Bearbeitungsrechte der zugehörigen Gemeinde.
 *
 * Eine globale Übersicht wird nicht angeboten.
 */
class StreetRangePolicy
{
    use HandlesAuthorization;

    /**
     * Verweigert das Auflisten aller Straßenbereiche, weil diese immer einer Gemeinde zugeordnet sind.
     *
     * @param  User  $user  Anfragender Benutzer
     * @return bool Immer false
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Erlaubt das Ansehen eines Straßenbereichs, wenn der Benutzer die zugehörige Gemeinde bearbeiten darf.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  StreetRange  $streetRange  Straßenbereich mit zugehöriger Gemeinde
     * @return bool Ergebnis der update-Berechtigung auf der Gemeinde
     */
    public function view(User $user, StreetRange $streetRange): bool
    {
        return $user->can('update', $streetRange->parish);
    }

    /**
     * Erlaubt das Anlegen eines Straßenbereichs nur in Gemeinden, die der Benutzer bearbeiten darf.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Parish  $parish  Gemeinde, für die der Bereich angelegt wird
     * @return bool Ergebnis der update-Berechtigung auf der Gemeinde
     */
    public function create(User $user, Parish $parish): bool
    {
        return $user->can('update', $parish);
    }

    /**
     * Erlaubt das Ändern eines Straßenbereichs, wenn die zugehörige Gemeinde bearbeitet werden darf.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  StreetRange  $streetRange  Zu ändernder Straßenbereich
     * @return bool Ergebnis der update-Berechtigung auf der Gemeinde
     */
    public function update(User $user, StreetRange $streetRange): bool
    {
        return $user->can('update', $streetRange->parish);
    }

    /**
     * Erlaubt das Löschen eines Straßenbereichs, wenn die zugehörige Gemeinde bearbeitet werden darf.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  StreetRange  $streetRange  Zu löschender Straßenbereich
     * @return bool Ergebnis der update-Berechtigung auf der Gemeinde
     */
    public function delete(User $user, StreetRange $streetRange): bool
    {
        return $user->can('update', $streetRange->parish);
    }
}
