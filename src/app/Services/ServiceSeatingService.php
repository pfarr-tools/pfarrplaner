<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace App\Services;

use App\Models\Service;
use App\Seating\AbstractSeatFinder;
use App\Seating\MaximumBasedSeatFinder;
use App\Seating\RowBasedSeatFinder;

/**
 * Wählt Sitzplatzmodelle für Gottesdienste aus und liefert Kapazitäts- und
 * Platzinformationen unabhängig vom Service-Modell.
 */
class ServiceSeatingService
{
    /**
     * Ermittelt den passenden Sitzplatzfinder für den Gottesdienst.
     */
    public function seatFinder(Service $service): AbstractSeatFinder
    {
        $location = $service->location;
        if (is_object($location) && (isset($location->seatingSections) && count($location->seatingSections) > 0)) {
            return new RowBasedSeatFinder($service);
        }

        return new MaximumBasedSeatFinder($service);
    }

    /**
     * Formatiert die Anzahl freier Plätze.
     */
    public function freeSeatsText(Service $service): string
    {
        return (string) $this->seatFinder($service)->freeSeatsText();
    }

    /**
     * Bestimmt, ob für den Gottesdienst Sitzplätze verwaltet werden.
     */
    public function hasSeats(Service $service): bool
    {
        return (bool) $this->seatFinder($service)->hasSeats;
    }

    /**
     * Liefert die maximale Kapazität des Gottesdienstorts.
     */
    public function maximumCapacity(Service $service): int
    {
        return (int) $this->seatFinder($service)->maximumCapacity();
    }

    /**
     * Liefert die verbleibende Platzkapazität.
     */
    public function remainingCapacity(Service $service): int
    {
        $capacity = $this->seatFinder($service)->remainingCapacity();

        return is_int($capacity) ? $capacity : 0;
    }

    /**
     * Liefert die Sitzplatzbelegung als Tabelle.
     *
     * @return array<int|string, mixed>
     */
    public function seatingTable(Service $service): array
    {
        return $this->seatFinder($service)->getSeatingTable();
    }

    /**
     * Schätzt die anwesenden Personen aus Mitwirkenden und Buchungen.
     */
    public function estimatePeoplePresent(Service $service): int
    {
        $count = $service->participants->count();
        foreach ($service->bookings as $booking) {
            $number = $booking->number;
            $count += is_numeric($number) ? (int) $number : 0;
        }

        return $count;
    }
}
