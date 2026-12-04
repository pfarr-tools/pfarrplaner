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
use App\Models\Seating\Booking;
use App\Models\Service;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Regelt den Zugriff auf Sitzplatzbuchungen über die Bearbeitungsrechte des zugehörigen Gottesdienstes.
 *
 * Buchungen sind nur im Kontext ihres Gottesdienstes erreichbar, nicht als eigene Liste.
 */
class BookingPolicy
{
    use HandlesAuthorization;

    /**
     * Verweigert das Auflisten aller Buchungen, weil Buchungen immer einem Gottesdienst zugeordnet sind.
     *
     * @param  User  $user  Anfragender Benutzer
     * @return bool Immer false
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Erlaubt das Ansehen einer Buchung, wenn der Benutzer den zugehörigen Gottesdienst bearbeiten darf.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Booking  $booking  Buchung mit zugehörigem Gottesdienst
     * @return bool Ergebnis der update-Berechtigung auf dem Gottesdienst
     */
    public function view(User $user, Booking $booking): bool
    {
        return $user->can('update', $booking->service);
    }

    /**
     * Erlaubt das Anlegen einer Buchung nur in Gottesdiensten, die der Benutzer bearbeiten darf.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Service  $service  Gottesdienst, für den die Buchung angelegt wird
     * @return bool Ergebnis der update-Berechtigung auf dem Gottesdienst
     */
    public function create(User $user, Service $service): bool
    {
        return $user->can('update', $service);
    }

    /**
     * Erlaubt das Ändern einer Buchung, wenn der zugehörige Gottesdienst bearbeitet werden darf.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Booking  $booking  Zu ändernde Buchung
     * @return bool Ergebnis der update-Berechtigung auf dem Gottesdienst
     */
    public function update(User $user, Booking $booking): bool
    {
        return $user->can('update', $booking->service);
    }

    /**
     * Erlaubt das Löschen einer Buchung, wenn der zugehörige Gottesdienst bearbeitet werden darf.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Booking  $booking  Zu löschende Buchung
     * @return bool Ergebnis der update-Berechtigung auf dem Gottesdienst
     */
    public function delete(User $user, Booking $booking): bool
    {
        return $user->can('update', $booking->service);
    }
}
