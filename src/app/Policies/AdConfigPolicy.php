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

use App\Models\Ads\AdConfig;
use App\Models\People\User;
use App\Models\Service;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Regelt den Zugriff auf Werbeeinstellungen über die Rechte des zugehörigen Gottesdienstes.
 *
 * Es gibt keine globale Liste; alle Entscheidungen werden von der ServicePolicy abgeleitet.
 */
class AdConfigPolicy
{
    use HandlesAuthorization;

    /**
     * Verweigert das Auflisten aller Werbeeinstellungen, weil diese nur über ihren Gottesdienst erreichbar sind.
     *
     * @param  User  $user  Anfragender Benutzer
     * @return bool Immer false
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Erlaubt das Ansehen einer Werbeeinstellung, wenn der Benutzer den zugehörigen Gottesdienst ansehen darf.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  AdConfig  $adConfig  Werbeeinstellung mit zugehörigem Gottesdienst
     * @return bool Ergebnis der view-Berechtigung auf dem Gottesdienst
     */
    public function view(User $user, AdConfig $adConfig): bool
    {
        return $user->can('view', $adConfig->service);
    }

    /**
     * Erlaubt das Anlegen einer Werbeeinstellung nur für Gottesdienste, die der Benutzer bearbeiten darf.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Service  $service  Gottesdienst, für den die Einstellung angelegt wird
     * @return bool Ergebnis der update-Berechtigung auf dem Gottesdienst
     */
    public function create(User $user, Service $service): bool
    {
        return $user->can('update', $service);
    }

    /**
     * Erlaubt das Ändern einer Werbeeinstellung nur, wenn der zugehörige Gottesdienst bearbeitet werden darf.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  AdConfig  $adConfig  Zu ändernde Werbeeinstellung
     * @return bool Ergebnis der update-Berechtigung auf dem Gottesdienst
     */
    public function update(User $user, AdConfig $adConfig): bool
    {
        return $user->can('update', $adConfig->service);
    }

    /**
     * Erlaubt das Löschen einer Werbeeinstellung nur, wenn der zugehörige Gottesdienst bearbeitet werden darf.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  AdConfig  $adConfig  Zu löschende Werbeeinstellung
     * @return bool Ergebnis der update-Berechtigung auf dem Gottesdienst
     */
    public function delete(User $user, AdConfig $adConfig): bool
    {
        return $user->can('update', $adConfig->service);
    }

    /**
     * Erlaubt das Wiederherstellen einer gelöschten Werbeeinstellung bei entsprechendem Bearbeitungsrecht am Gottesdienst.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  AdConfig  $adConfig  Wiederherzustellende Werbeeinstellung
     * @return bool Ergebnis der update-Berechtigung auf dem Gottesdienst
     */
    public function restore(User $user, AdConfig $adConfig): bool
    {
        return $user->can('update', $adConfig->service);
    }

    /**
     * Erlaubt das endgültige Löschen einer Werbeeinstellung bei entsprechendem Bearbeitungsrecht am Gottesdienst.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  AdConfig  $adConfig  Endgültig zu löschende Werbeeinstellung
     * @return bool Ergebnis der update-Berechtigung auf dem Gottesdienst
     */
    public function forceDelete(User $user, AdConfig $adConfig): bool
    {
        return $user->can('update', $adConfig->service);
    }
}
