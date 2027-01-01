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

namespace App\Calendars\LocalEventCalendars;

use App\Calendar\Data\CalendarQuery;
use App\Models\Location;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Stellt die Veranstaltungsorte des angemeldeten Benutzers als auswählbare Kalender dar.
 *
 * Ein ausgewählter Ortskalender filtert Termine auf diesen Ort und übernimmt bei neuen
 * Terminen den Ort samt zugehöriger Gemeinde und der konfigurierten Startzeit.
 */
class LocationLocalEventCalendar extends AbstractLocalEventCalendar
{
    protected static $group = 'Veranstaltungsorte';

    /**
     * Liefert die Veranstaltungsorte des angemeldeten Benutzers als Kalenderliste.
     *
     * @return list<array{id: string, name: string, group: string}> Kalendereinträge für alle zugänglichen Orte.
     */
    public static function list(): array
    {
        $calendars = [];
        $user = Auth::user();
        if ($user === null) {
            return $calendars;
        }
        foreach (Location::inCities($user->cities->pluck('id'))->get() as $location) {
            $calendars[] = static::getEntry($location->id, $location->name);
        }

        return $calendars;
    }

    /**
     * Schränkt die Abfrage auf die Gottesdienste am ausgewählten Veranstaltungsort ein.
     *
     * @param  Builder<Service>  $query  Ausgangsabfrage über Gottesdienste.
     * @return Builder<Service> Abfrage mit dem Ortsfilter.
     */
    public function adjustQuery(Builder $query): Builder
    {
        return $query->where('location_id', $this->id);
    }

    /**
     * Überträgt den Ortsfilter auf die zentrale Kalenderabfrage.
     */
    public function applyToCalendarQuery(CalendarQuery $query): CalendarQuery
    {
        return $query->withLocationIds([$this->id]);
    }

    /**
     * Ergänzt neue Termine um Veranstaltungsort, Gemeinde und Startzeit.
     *
     * Die Startzeit wird aus der Ortskonfiguration übernommen und fällt auf 10:00 Uhr zurück.
     * Bereits gesetzte Daten bleiben unverändert.
     *
     * @param  array<string, mixed>  $data  Attribute des neuen Termins.
     * @return array<string, mixed> Attribute mit den Vorgaben des Kalenders.
     */
    public function presetData(array $data): array
    {
        $data = parent::presetData($data);

        $location = Location::find($this->id);
        if ($location === null) {
            return $data;
        }
        $data['city_id'] = $location->city_id;
        $data['location_id'] = $location->id;

        /** @var Carbon $date */
        $date = $data['date'] ?? Carbon::parse('next Sunday');
        if ($location->default_time !== null && $location->default_time !== '') {
            $data['date'] ??= Carbon::parse($date->format('Y-m-d').' '.$location->default_time, 'Europe/Berlin');
        } else {
            $data['date'] ??= Carbon::parse($date->format('Y-m-d').' 10:00:00', 'Europe/Berlin');
        }

        return $data;
    }
}
