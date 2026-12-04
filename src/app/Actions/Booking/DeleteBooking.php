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

namespace App\Actions\Booking;

use App\Actions\AbstractDeleteAction;
use App\Contracts\Booking\DeletesBookings;
use App\Events\Models\Booking\DeletedBooking;
use App\Models\People\User;
use App\Models\Seating\Booking;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht eine bestehende Platzbuchung.
 *
 * Die Löschberechtigung wird geprüft, die Buchung aus der Datenbank entfernt
 * und ein DeletedBooking-Ereignis ausgelöst.
 */
class DeleteBooking extends AbstractDeleteAction implements DeletesBookings
{
    protected Booking $booking;

    /**
     * Gibt die Bearbeitungsseite des zugehörigen Gottesdienstes mit dem Reiter für Anmeldungen zurück.
     */
    public function redirectTo(): string
    {
        return route('service.edit', ['service' => $this->booking->service->slug ?? '', 'tab' => 'registrations']);
    }

    /**
     * Löscht die Buchung nach der Autorisierung und merkt sie für die Zielroute vor.
     *
     * @param  User  $user  Benutzer, dessen Löschberechtigung geprüft wird.
     * @param  Booking  $booking  Zu löschende Buchung.
     * @return bool|null Ergebnis des Datenbanklöschvorgangs.
     */
    public function delete(User $user, Booking $booking): ?bool
    {
        $this->booking = $booking;
        Gate::forUser($user)->authorize('delete', $booking);
        $result = $booking->delete();
        DeletedBooking::dispatch($user, $booking);
        $this->messages = ['success' => 'Die Buchung wurde gelöscht.'];

        return $result;
    }
}
