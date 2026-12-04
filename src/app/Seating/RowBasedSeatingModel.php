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

/**
 * Sitzverfahren mit reihenweiser Vergabe von Plätzen.
 *
 * Das Modell bewertet, wie gut eine Buchung in eine Reihe passt, und berücksichtigt dabei
 * Reihen, die in zwei oder mehr Bereiche unterteilt sind. Bereits belegte Bereiche werden
 * bei der Kapazitätsprüfung abgezogen.
 */
class RowBasedSeatingModel extends AbstractSeatingModel
{
    /** @var string Display name of the row-based seating model. */
    protected $title = 'Reihenbasiert';

    /**
     * Determine the number of free seats in the given row.
     *
     * @param  SeatingRow  $row  Row to inspect.
     * @return int Number of free seats, or zero when the row has no capacity left.
     */
    public function rowCapacity(SeatingRow $row)
    {
        $dividesInto = $row->divides_into ?? 1;

        // check if we still have space in this row
        if (($x = count($row->bookings)) !== 0) {
            // all divided seats booked?
            if ($x >= $dividesInto) {
                return 0;
            }
            // only one booking, but complete row?
            if ($row->bookings[0]->number > 2) {
                return 0;
            }

            return ($dividesInto - $x) * 2;
        } else {
            return $row->seats ?? 0;
        }
    }

    /**
     * Rate how well a booking of the given size fits into this row.
     *
     * @param  SeatingRow  $row  Row to inspect.
     * @param  int  $number  Number of seats to place.
     * @return int Impact rating, or -1 when the booking does not fit.
     */
    public function impact(SeatingRow $row, $number)
    {
        $dividesInto = $row->divides_into ?? 1;
        if ($number > ($row->seats ?? 0)) {
            return -1;
        }

        // check if we still have space in this row
        if (($x = count($row->bookings)) !== 0) {
            // partially booked -> no more than two people possible
            if ($number > 2) {
                return -1;
            }
            // all divided seats booked?
            if ($x >= $dividesInto) {
                return -1;
            }
            // only one booking, but complete row?
            if ($row->bookings[0]->number > 2) {
                return -1;
            }
        }

        if (($dividesInto > 1) && ($number <= 2)) {
            $remaining = ($dividesInto - 1) * 2;

            return ($row->seats ?? 0) - $remaining;
        } else {
            return $row->seats ?? 0;
        }
    }

    /**
     * @param  SeatingRow  $row  Row to book.
     * @param  Booking  $booking  Booking to place.
     * @return mixed
     */
    public function book(SeatingRow $row, Booking $booking)
    {
        $row->bookings[] = $booking;
    }

    /**
     * Check whether another booking can be placed in this row.
     *
     * @param  SeatingRow  $row  Row to check.
     * @return bool True when the row still accepts another booking.
     */
    public function isAvailable(SeatingRow $row)
    {
        $dividesInto = $row->divides_into ?? 1;
        if (($x = count($row->bookings)) !== 0) {
            if ($x >= $dividesInto) {
                return false;
            }
            if ($row->bookings[0]->number > 2) {
                return false;
            }
        }

        return true;
    }

    /**
     * Determine the number of remaining seats in the given row.
     *
     * @param  SeatingRow  $row  Row to inspect.
     * @return int Remaining seats, or -1 if the number cannot be determined.
     */
    public function remainingSeats(SeatingRow $row)
    {
        if (! $this->isAvailable($row)) {
            return 0;
        }
        if (count($row->bookings) == 0) {
            return $row->seats ?? 0;
        }

        return -1;
    }
}
