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

use App\Actions\AbstractUpdateAction;
use App\Contracts\Booking\UpdatesBookings;
use App\Events\Models\Booking\UpdatedBooking;
use App\Models\People\User;
use App\Models\Seating\Booking;
use App\Models\Service;
use App\Rules\Seatable;
use App\Rules\SeatableFixed;
use App\Support\Seating\BookingSeatAllocator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Ändert eine bestehende Platzbuchung.
 *
 * Die Eingaben werden um die Kennungen von Buchung und Gottesdienst ergänzt,
 * gegen die Sitzplatzregeln validiert und gespeichert. Anschließend wird ein
 * UpdatedBooking-Ereignis ausgelöst. Prüfung und Speicherung sind gegen
 * parallele Anmeldungen durch eine Sperre auf dem Gottesdienst serialisiert.
 */
class UpdateBooking extends AbstractUpdateAction implements UpdatesBookings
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
     * Ändert eine Anmeldung unter der Datenbanksperre ihres Gottesdienstes.
     *
     * Die Buchung wird innerhalb der Transaktion neu geladen, damit die
     * Sitzplatzprüfung nicht auf einem veralteten Modell arbeitet. Lehnt die
     * Prüfung die Änderung ab, bleiben die gespeicherten Daten unverändert.
     *
     * @param  User  $user  Angemeldete Person, die die Buchung ändert.
     * @param  Booking  $booking  Zu ändernde Buchung.
     * @param  array<string, mixed>  $input  Eingaben des Bearbeitungsformulars.
     * @return Booking Geänderte Buchung.
     */
    public function update(User $user, Booking $booking, array $input): Booking
    {
        $this->booking = $booking;
        Gate::forUser($user)->authorize('update', $booking);

        /** @var BookingSeatAllocator $allocator Sperrt den Gottesdienst für die gesamte Änderung. */
        $allocator = app(BookingSeatAllocator::class);

        return $allocator->forService($booking->service_id, function (Service $service) use ($user, $booking, $input): Booking {
            /** @var Booking $freshBooking Aktueller Stand der Buchung unter der Sperre. */
            $freshBooking = $service->bookings()->whereKey($booking->getKey())->firstOrFail();
            $input['service_id'] = $freshBooking->service_id;
            $input['booking_id'] = $freshBooking->id;
            $input = $this->validateAndNormalize($input);
            unset($input['booking_id']);

            $freshBooking->update($input);
            UpdatedBooking::dispatch($user, $freshBooking);
            $this->messages = ['success' => 'Die Buchung wurde erfolgreich geändert.'];

            return $freshBooking;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function validateAndNormalize(array $input): array
    {
        /** @var array{number: array<int, mixed>, fixed_seat: array<int, mixed>} $rules */
        $rules = Booking::$validationRules;
        $rules['number'][] = new Seatable('booking_id');
        $rules['fixed_seat'][] = new SeatableFixed('booking_id');

        /**
         * @var array{fixed_seat?: string|null, override_seats?: int|string|null, override_split?: string|null, ...} $input
         */
        $input = Validator::make($input, $rules)->validateWithBag('updateBooking');
        $input['fixed_seat'] = strtoupper($input['fixed_seat'] ?? '');
        $input['override_seats'] = strtoupper((string) ($input['override_seats'] ?? ''));
        $input['override_split'] = strtoupper($input['override_split'] ?? '');

        return $input;
    }
}
