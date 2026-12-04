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

use App\Models\Leave\Absence;
use App\Models\Leave\Replacement;
use App\Models\People\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Regelt den Zugriff auf Urlaubsvertretungen über die Rechte der zugehörigen Abwesenheit.
 *
 * Es gibt keine globale Liste; alle Entscheidungen werden von der Abwesenheit abgeleitet.
 */
class ReplacementPolicy
{
    use HandlesAuthorization;

    /**
     * Verweigert das Auflisten aller Vertretungen, weil diese immer einer Abwesenheit zugeordnet sind.
     *
     * @param  User  $user  Anfragender Benutzer
     * @return bool Immer false
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Erlaubt das Ansehen einer Vertretung, wenn der Benutzer die zugehörige Abwesenheit ansehen darf.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Replacement  $replacement  Vertretung mit zugehöriger Abwesenheit
     * @return bool Ergebnis der view-Berechtigung auf der Abwesenheit
     */
    public function view(User $user, Replacement $replacement): bool
    {
        return $user->can('view', $replacement->absence);
    }

    /**
     * Erlaubt das Anlegen einer Vertretung nur in Abwesenheiten, die der Benutzer bearbeiten darf.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Absence  $absence  Abwesenheit, für die die Vertretung angelegt wird
     * @return bool Ergebnis der update-Berechtigung auf der Abwesenheit
     */
    public function create(User $user, Absence $absence): bool
    {
        return $user->can('update', $absence);
    }

    /**
     * Erlaubt das Ändern einer Vertretung, wenn die zugehörige Abwesenheit bearbeitet werden darf.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Replacement  $replacement  Zu ändernde Vertretung
     * @return bool Ergebnis der update-Berechtigung auf der Abwesenheit
     */
    public function update(User $user, Replacement $replacement): bool
    {
        return $user->can('update', $replacement->absence);
    }

    /**
     * Erlaubt das Löschen einer Vertretung, wenn die zugehörige Abwesenheit gelöscht werden darf.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Replacement  $replacement  Zu löschende Vertretung
     * @return bool Ergebnis der delete-Berechtigung auf der Abwesenheit
     */
    public function delete(User $user, Replacement $replacement): bool
    {
        return $user->can('delete', $replacement->absence);
    }
}
