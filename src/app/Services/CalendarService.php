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

namespace App\Services;

use App\Models\Calendar\Day;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Service for calendar periods, filters and holidays. */
class CalendarService
{
    /**
     * @param  int  $year
     * @param  int  $month
     * @return Collection<int, Day>
     */
    public static function initializeMonth($year, $month)
    {
        /** @var Collection<int, Day> $days */
        $days = collect();
        $today = Carbon::create($year, $month, 1, 0, 0, 0);
        if ($today === null) {
            return $days;
        }
        while ($today->month == $month) {
            if ($today->dayOfWeek == 0) {
                $day = Day::create(
                    [
                        'date' => $today->format('d.m.Y'),
                        'name' => '',
                        'description' => '',
                    ]
                );
                $days->push($day);
            }
            $today->addDay();
        }

        return $days;
    }

    /**
     * Get the location filter either from request or from a user setting
     *
     * @param  Collection<int, Location>  $possibleLocations  Locations available to the user.
     * @param  User  $user  User whose filter setting is read and updated.
     * @return array<int, int|string> Selected location IDs.
     */
    public static function getLocationsFilter(Request $request, $possibleLocations, $user): array
    {
        if (! $user->hasSetting('calendar_filter_locations')) {
            $user->setSetting('calendar_filter_locations', '');
        }
        if ($request->has('filter_location')) {
            /** @var string $filterLocation */
            $filterLocation = $request->input('filter_location');
            if ($filterLocation == '') {
                $filteredLocations = [];
            } else {
                /** @var array<int, string> $filteredLocations */
                $filteredLocations = (clone $possibleLocations)->filter(
                    function (Location $location) use ($filterLocation): bool {
                        // Die Filter-IDs kommen als kommaseparierter String aus dem Request.
                        return in_array((string) $location->id, explode(',', $filterLocation), true);
                    }
                )->pluck('id')->toArray();
            }
            $user->setSetting('calendar_filter_locations', implode(',', $filteredLocations));
        } else {
            if ($user->getSetting('calendar_filter_locations', '') === '') {
                return [];
            }
            /** @var string $filterSetting */
            $filterSetting = $user->getSetting('calendar_filter_locations', []);
            $filteredLocations = explode(',', $filterSetting);
        }

        return $filteredLocations;
    }

    /**
     * @return list<array<string, mixed>> Holidays with start, end and name.
     *
     * @throws \Exception
     */
    public static function getHolidays(Carbon $start, Carbon $end)
    {
        try {
            /** @var string $vacationState */
            $vacationState = config('calendar.vacation_state');
            $url = 'https://openholidaysapi.org/SchoolHolidays?countryIsoCode=DE&subdivisionCode=DE-'
                .$vacationState
                .'&languageIsoCode=DE&validFrom='
                .$start->format('Y-m-d')
                .'&validTo='
                .$end->format('Y-m-d');

            $raw = json_decode(file_get_contents($url) ?: '', true);
        } catch (\ErrorException $e) {
            return [];
        }
        if (! is_array($raw)) {
            return [];
        }
        $holidays = [];
        foreach ($raw as $holiday) {
            /** @var array{startDate: string, endDate: string, name: list<array{text: string}>} $holiday */
            $holidays[] = [
                'start' => new Carbon($holiday['startDate']),
                'end' => (new Carbon($holiday['endDate']))->addDay()->subSecond(),
                'name' => $holiday['name'][0]['text'],
            ];
        }

        return $holidays;
    }

    /**
     * Get the start of a year or month as Carbon object
     *
     * @param  Carbon|int  $year  Year
     * @param  null|int  $month  Month
     * @return Carbon Start of year/month
     */
    public static function getStartOfPeriod($year, $month = null)
    {
        if ($year instanceof Carbon) {
            return $year->setDay(1)->setTime(0, 0, 0);
        }
        if ($month === null || $month === 0) {
            [$year, $month] = explode('-', (string) $year);
        }

        return new Carbon($year.'-'.$month.'-01 0:00:00');
    }

    /**
     * Add liturgically relevant dates missing from the current month payload.
     *
     * @param  Carbon  $date  Date within the target month.
     * @param  Collection<int, string>  $days  Existing date values.
     * @return Collection<int, string> Updated unique, sorted dates.
     */
    public static function addMissingDefaultDays($date, $days)
    {
        $currentDate = $date->copy()->firstOfMonth()->startOfDay();
        /** @var array<string, mixed> $litInfo */
        $litInfo = LiturgyService::getYear($currentDate->year);
        while ($currentDate <= $date->endOfMonth()) {
            if (isset($litInfo[$currentDate->format('Y-m-d')])) {
                $days->push($currentDate->format('Y-m-d'));
            }
            $currentDate->addDay();
        }

        return $days->unique()->sort();
    }

    /**
     * Build the compact month payload using the central CalendarQueryService.
     *
     * @return array<string, mixed>
     */
    public static function buildMonthPayload(Carbon $date, User $user): array
    {
        return app(CalendarWebQueryService::class)->buildMonthPayload($date, $user);
    }
}
