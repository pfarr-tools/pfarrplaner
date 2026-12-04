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

use App\Http\Resources\Calendar\CalendarAbsenceResource;
use App\Http\Resources\Calendar\CalendarMonthServiceResource;
use App\Models\Calendar\Day;
use App\Models\Leave\Absence;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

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
     * Build the compact month payload for the calendar view.
     *
     * @return array<string, mixed>
     */
    public static function buildMonthPayload(Carbon $date, User $user): array
    {
        $monthStart = $date->copy()->firstOfMonth()->startOfDay();
        $monthEnd = $date->copy()->endOfMonth()->endOfDay();

        /** @var Collection<int, string> $dates */
        $dates = Service::setEagerLoads([])->with([])
            ->select(DB::raw('DISTINCT DATE(services.date) as day'))
            ->servicesOnly()
            ->inCities($user->visibleCities)
            ->inMonthByDate($date)
            ->orderBy('day', 'asc')
            ->get()->pluck('day');

        $dates = self::addMissingDefaultDays($date->copy(), $dates);
        $days = self::initializeMonthDayMap($dates, $date);

        $services = self::loadMonthServices($date, $user);
        self::addServicesToDays($days, $services, $user);

        $absences = self::loadMonthAbsences($monthStart, $monthEnd, $user);
        self::addAbsencesToDays($days, $absences, $monthStart, $monthEnd);

        return [
            'data' => $days,
            'loadedDate' => $date->format('Y-m'),
            'returnRoute' => RedirectorService::backRoute(),
        ];
    }

    /**
     * Initialize the day map for a calendar month.
     *
     * @param  Collection<int, string>  $dates  Dates in the current month.
     * @return array<string, array{services: array<int|string, list<mixed>>}>
     */
    protected static function initializeMonthDayMap(Collection $dates, Carbon $date): array
    {
        $days = [];
        /** @var array{Tage?: array<string, list<array<string, mixed>>>} $liturgyYear */
        $liturgyYear = LiturgyService::getYear($date->year);
        $liturgyDays = $liturgyYear['Tage'] ?? [];

        foreach ($dates as $rawDate) {
            $dayDate = Carbon::parse($rawDate)->startOfDay();
            $liturgy = $liturgyDays[$dayDate->format('Y-m-d')] ?? [];
            $primaryLiturgy = $liturgy[0] ?? [];
            $days[$dayDate->format('Y-m-d')] = [
                'date' => $dayDate->format('Y-m-d'),
                'liturgy' => isset($primaryLiturgy['Bezeichnung']) ? [
                    'title' => $primaryLiturgy['Bezeichnung'],
                    'litColor' => $primaryLiturgy['CSS-Farbe'],
                    'feastCircleName' => $primaryLiturgy['Festkreis'],
                    'perikope' => $primaryLiturgy['Predigt'],
                ] : [],
                'absences' => [],
                'services' => [],
            ];
        }

        ksort($days);

        return $days;
    }

    /**
     * Load the services needed for the month view in one batch.
     *
     * @return Collection<int, Service>
     */
    protected static function loadMonthServices(Carbon $date, User $user): Collection
    {
        $services = Service::setEagerLoads([])->with([
            'location:id,name,default_time,city_id',
            'city:id,name,youtube_channel_url,default_ministries',
            'participants:id,first_name,last_name,title',
            'baptisms:id,service_id,candidate_name',
            'funerals:id,service_id,buried_name,type',
            'weddings:id,service_id,spouse1_name,spouse1_birth_name,spouse2_name,spouse2_birth_name',
            'relatedCities:id',
        ])->servicesOnly()
            ->inMonthByDate($date)
            ->inCities($user->visibleCities)
            ->ordered()
            ->get();

        $services->each(function (Service $service) {
            $service->setAttribute('participantText', self::buildParticipantText($service));
        });

        return $services;
    }

    /**
     * Load the absences shown in the month header.
     *
     * @return Collection<int, Absence>
     */
    protected static function loadMonthAbsences(Carbon $start, Carbon $end, User $user): Collection
    {
        return Absence::setEagerLoads([])->with([
            'user' => function (BelongsTo $query): void {
                /** @var Builder<User> $relationQuery */
                $relationQuery = $query->getQuery();
                $relationQuery->setEagerLoads([])->with([]);
            },
            'replacements.users' => function (BelongsToMany $query): void {
                /** @var Builder<User> $relationQuery */
                $relationQuery = $query->getQuery();
                $relationQuery->setEagerLoads([])->with([]);
            },
        ])->byPeriod($start, $end)
            ->visibleForUser($user)
            ->showInCalendar()
            ->get();
    }

    /**
     * Attach service data to the day map keyed by visible city.
     *
     * @param  array<string, array{services: array<int|string, list<mixed>>}>  $days
     * @param  Collection<int, Service>  $services
     */
    protected static function addServicesToDays(array &$days, Collection $services, User $user): void
    {
        /** @var Service $service */
        foreach ($services as $service) {
            $date = $service->date;
            if ($date === null) {
                continue;
            }
            $dayKey = $date->format('Y-m-d');
            if (! isset($days[$dayKey])) {
                continue;
            }

            /** @var Collection<int, int|string> $cityIds */
            $cityIds = collect([$service->city_id])
                ->merge($service->relatedCities->pluck('id'))
                ->unique()
                ->values();

            $gate = Gate::forUser($user);
            $service->setAttribute('can_self_assign', $gate->allows('selfAssign', $service));
            $service->setAttribute(
                'self_assign_via_predicant_claim',
                ! $gate->allows('update', $service) && $gate->allows('claimPredicant', $service)
            );
            $resource = (new CalendarMonthServiceResource($service))->resolve();

            foreach ($cityIds as $cityId) {
                if (! is_int($cityId) && ! is_string($cityId)) {
                    continue;
                }
                if (! isset($days[$dayKey]['services'][$cityId])) {
                    $days[$dayKey]['services'][$cityId] = [];
                }
                $days[$dayKey]['services'][$cityId][] = $resource;
            }
        }
    }

    /**
     * Attach absences to all affected days inside the month.
     *
     * @param  array<string, array<string, mixed>>  $days
     * @param  Collection<int, Absence>  $absences
     */
    protected static function addAbsencesToDays(array &$days, Collection $absences, Carbon $monthStart, Carbon $monthEnd): void
    {
        /** @var Absence $absence */
        foreach ($absences as $absence) {
            $currentDate = $absence->from->copy()->startOfDay()->max($monthStart->copy());
            $lastDate = $absence->to->copy()->endOfDay()->min($monthEnd->copy());
            $absenceResource = (new CalendarAbsenceResource($absence))->resolve();

            while ($currentDate <= $lastDate) {
                $dayKey = $currentDate->format('Y-m-d');
                if (isset($days[$dayKey])) {
                    $absences = $days[$dayKey]['absences'] ?? [];
                    if (! is_array($absences)) {
                        $absences = [];
                    }
                    $absences[] = $absenceResource;
                    $days[$dayKey]['absences'] = $absences;
                }
                $currentDate->addDay();
            }
        }
    }

    /**
     * Build compact participant strings for a month service card.
     *
     * @return array<string, string>
     */
    protected static function buildParticipantText(Service $service): array
    {
        $result = [];

        foreach ($service->participants->groupBy('pivot.category') as $category => $participants) {
            /** @var string $category */
            $categoryKey = $category;
            $result[$categoryKey] = $participants->map(function (User $participant) {
                $name = trim(implode(' ', array_filter([
                    $participant->title,
                    $participant->first_name,
                    $participant->last_name,
                ], static fn (?string $part): bool => $part !== null && $part !== '')));

                return $name !== '' ? $name : $participant->name;
            })->join(' | ');
        }

        return $result;
    }
}
