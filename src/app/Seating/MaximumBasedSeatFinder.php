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

namespace App\Seating;

use App\Models\Seating\Booking;
use App\Models\Seating\SeatingRow;
use App\Models\Service;
use Illuminate\Support\Collection;

/**
 * Sitzplatzfinder für Gottesdienste ohne feste Plätze.
 *
 * Geprüft wird nur, ob die Anzahl der Anmeldungen unterhalb der maximal zulässigen
 * Teilnehmerzahl liegt. Ohne gesetztes Maximum gilt eine praktisch unbegrenzte Kapazität.
 */
class MaximumBasedSeatFinder extends AbstractSeatFinder
{
    public const UNLIMITED = 999999;

    public $viewName = 'maxBased';

    public $hasSeats = false;

    /**
     * Initialisiert den Finder mit dem Gottesdienst, dessen Anmeldungen gezählt werden.
     *
     * @param  Service  $service  Gottesdienst, für den die Kapazität geprüft wird.
     * @param  bool  $preloadExistingBookings  Ob vorhandene Buchungen vorab geladen werden.
     */
    public function __construct(Service $service, $preloadExistingBookings = true)
    {
        parent::__construct($service, $preloadExistingBookings);
    }

    /**
     * Check whether the requested number of people can still be seated.
     *
     * @param  int  $number  Number of people.
     * @param  string  $fixedSeat  Desired fixed seating position.
     * @param  string  $overrideSeats  Override for the number of seats.
     * @param  string  $overrideSplit  Override for the split configuration.
     * @param  Collection<int, Booking>|null  $bookings  Existing bookings.
     * @return bool True if the booking can be added.
     */
    public function find($number, $fixedSeat = '', $overrideSeats = '', $overrideSplit = '', $bookings = null)
    {
        return $this->remainingCapacity() - $number >= 0;
    }

    /**
     * @param  mixed  $data  Proposed booking data.
     */
    public function checkIfBookingCanBeChanged(Booking $booking, $data): bool
    {
        /** @var array{number: int} $bookingData Vorgeschlagene Buchungsdaten. */
        $bookingData = $data;

        return ($this->remainingCapacity() + $booking->number - $bookingData['number']) >= 0;
    }

    /**
     * Liefert die Buchungen alphabetisch sortiert ohne Sitzplatzzuordnung.
     *
     * @return array{list: array<string, array{booking: Booking, row: SeatingRow}>, empty: array<int, mixed>, number: int}
     *                                                                                                                     Buchungen, leere Plätze und die Gesamtzahl angemeldeter Personen.
     */
    public function finalList()
    {
        $final = [];
        $number = 0;
        /** @var Booking $booking */
        foreach ($this->service->bookings as $booking) {
            $number += $booking->number;
            /** @var string $name Name der Buchung. */
            $name = $booking->name;
            /** @var string|null $firstName Vorname der Buchung. */
            $firstName = $booking->first_name;
            $sortKey = $name.($firstName !== null && $firstName !== '' ? ', '.$firstName : '');
            $final[$sortKey] = ['booking' => $booking, 'row' => new SeatingRow(['title' => ''])];
        }
        ksort($final);

        return ['list' => $final, 'empty' => [], 'number' => $number];
    }

    /**
     * Liefert die konfigurierte Höchstzahl oder den Wert für unbegrenzte Plätze.
     *
     * @return int Maximale Anzahl an Teilnehmern.
     */
    public function maximumCapacity()
    {
        return $this->service->registration_max ?? self::UNLIMITED;
    }

    /**
     * Zieht von der Höchstzahl die Summe aller bereits angemeldeten Personen ab.
     *
     * @param  Collection<int, Booking>|null  $bookings  Optionale Buchungen; die gespeicherten bleiben maßgeblich.
     * @return int Zahl der noch freien Plätze.
     */
    public function remainingCapacity($bookings = null)
    {
        if ($this->service->registration_max === null) {
            return self::UNLIMITED;
        }
        $seated = 0;
        /** @var Booking $booking */
        foreach ($this->service->bookings as $booking) {
            $seated += $booking->number;
        }

        return $this->maximumCapacity() - $seated;
    }

    /**
     * Liefert die Freiplätze als Text oder "unbegrenzt" ohne Höchstzahl.
     *
     * @return string Anzeigetext für freie Plätze.
     */
    public function freeSeatsText()
    {
        if ($this->service->registration_max === null) {
            return 'unbegrenzt';
        }

        return parent::freeSeatsText(); // TODO: Change the autogenerated stub
    }

    /**
     * Get a seating table arranged by booking codes
     */
    public function getSeatingTable(): array
    {
        $list = [];
        foreach ($this->service->bookings as $booking) {
            $list[$booking->code] = 'keine festen Plätze';
        }

        return $list;
    }

    /**
     * Formatiert die verbleibenden Plätze oder nennt sie als unbegrenzt.
     *
     * @param  string  $format  Optionales sprintf-Muster für die Anzahl freier Plätze.
     * @return string Formatierter Hinweis auf die freien Plätze.
     */
    public function remainingCapacityText($format = ''): string
    {
        if ($this->service->registration_max === null) {
            return 'unbegrenzte Plätze';
        }

        return parent::remainingCapacityText($format); // TODO: Change the autogenerated stub
    }
}
