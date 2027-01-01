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
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Basisklasse für lokal auswählbare Kalender.
 *
 * Ein Kalender wird über eine ID identifiziert, filtert Gottesdienste über eine Eloquent-Abfrage
 * und liefert Vorgabewerte für neu anzulegende Termine. Konkrete Kalender steuern außerdem,
 * welche Kalender für den angemeldeten Benutzer zur Auswahl stehen.
 */
abstract class AbstractLocalEventCalendar
{
    /** @var string Calendar group label. */
    protected static $group = '';

    /** @var string Calendar identifier. */
    protected $id;

    /**
     * @param  string  $id  Calendar identifier.
     */
    public function __construct($id)
    {
        $this->id = $id;
    }

    /**
     * Get all calendars of this type.
     *
     * @return array<int, array{id: string, name: string, group: string}> Calendar entries.
     */
    abstract public static function list(): array;

    /**
     * @param  Builder<Service>  $query  Query to restrict to the calendar.
     * @return Builder<Service>
     */
    abstract public function adjustQuery(Builder $query): Builder;

    /**
     * Überträgt den Kalenderfilter auf eine zentrale Kalenderabfrage.
     */
    public function applyToCalendarQuery(CalendarQuery $query): CalendarQuery
    {
        return $query;
    }

    /**
     * Get the key identifying this calendar type.
     */
    public static function getKey(): string
    {
        return Str::lcfirst(Str::replace(['App\\Calendars\\LocalEventCalendars\\', 'LocalEventCalendar'], ['', ''], get_called_class()));
    }

    /**
     * Build the entry describing a single local calendar.
     *
     * @param  int|string  $id  Calendar identifier.
     * @param  string  $name  Calendar name.
     * @return array{id: string, name: string, group: string} Calendar entry.
     */
    public static function getEntry($id, $name): array
    {
        return ['id' => static::getKey().':'.$id, 'name' => $name, 'group' => static::$group];
    }

    /**
     * Preset the data from the chosen local calendar for a new event
     *
     * @param  array<string, mixed>  $data  Service attributes.
     * @return array<string, mixed> Preset service attributes.
     */
    public function presetData(array $data): array
    {
        $data['event_class'] = 'event';

        return $data;
    }
}
