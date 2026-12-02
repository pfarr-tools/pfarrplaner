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

namespace App\Http\Controllers\Api;

use App\Calendars\LocalEventCalendars\LocalEventCalendarFactory;
use App\Http\Resources\OccurenceResource;
use App\Models\Calendar\Occurence;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * API-Controller für lokale Kalenderereignisse.
 *
 * Liefert die Vorkommnisse wiederkehrender Gottesdienste für einen Zeitraum
 * und eine Auswahl von Kalendern. Jeder Kalender filtert die Abfrage über seine
 * eigene adjustQuery()-Logik.
 */
class EventController
{
    /**
     * Return all occurences within the requested time range.
     *
     * @param  string  $calendar  Comma-separated calendar references.
     * @param  string  $start  Start of the requested range.
     * @param  string  $end  End of the requested range.
     * @return JsonResource Occurences in the requested range.
     */
    public function byRange(Request $request, string $calendar, string $start, string $end): JsonResource
    {
        $startDate = Carbon::parse(Str::beforeLast($start, '('));
        $endDate = Carbon::parse(Str::beforeLast($end, '('));

        $calendars = explode(',', $calendar);
        if (count($calendars) === 0) {
            return new JsonResource([]);
        }

        $occurences = Occurence::with('event')
            ->between($startDate, $endDate)
            ->whereHas('service', function (Builder $query) use ($calendars) {
                $ct = 0;
                foreach ($calendars as $calendarReference) {
                    $calendar = LocalEventCalendarFactory::get($calendarReference);
                    if ($ct == 0) {
                        $query->where(function (Builder $q) use ($calendar) {
                            $q = $calendar->adjustQuery($q);
                        });
                    } else {
                        $query->orWhere(function (Builder $q) use ($calendar) {
                            $q = $calendar->adjustQuery($q);
                        });
                    }
                    $ct++;
                }
            })
            ->orderBy('start')
            ->get();

        return OccurenceResource::collection($occurences);
    }
}
