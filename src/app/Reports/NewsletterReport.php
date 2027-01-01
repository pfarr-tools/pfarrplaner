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

namespace App\Reports;

use App\Calendar\Data\CalendarAccessContext;
use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Services\CalendarEventQueryService;
use App\Models\Announcements;
use App\Models\Calendar\Occurence;
use App\Models\Location;
use App\Publications\AdScheduleService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Class NewsletterReport
 */
class NewsletterReport extends AbstractWordDocumentReport
{
    /**
     * @var string
     */
    public $title = 'Newsletter';

    /**
     * @var string
     */
    public $group = 'Veröffentlichungen';

    /**
     * @var string
     */
    public $description = 'Gottesdienstliste für den Newsletter';

    /**
     * @var string
     */
    public $icon = 'fa fa-file-code';

    protected $inertia = true;

    /**
     * @return Response
     */
    public function setup()
    {
        $cities = $this->authenticatedUser()->cities;
        $locations = Location::inCities($cities->pluck('id'))->get();

        return Inertia::render('Report/Newsletter/Setup', compact('cities', 'locations'));
    }

    /**
     * Render the newsletter preview.
     *
     * @return Response|string
     */
    public function render(Request $request)
    {
        /** @var array{cities: array<int, int>, locations?: array<int, int>|null, start: string, end: string, includeWeeklyVerse?: bool} $data */
        $data = $request->validate(
            [
                'cities.*' => 'required|int|exists:cities,id',
                'locations' => 'nullable|array',
                'locations.*' => 'nullable|int|exists:locations,id',
                'start' => 'required|date',
                'end' => 'required|date',
                'includeWeeklyVerse' => 'bool',
            ]
        );

        $start = Carbon::parse($data['start'])->setTime(0, 0, 0);
        $end = Carbon::parse($data['end'])->setTime(23, 59, 59);
        $cityIds = [];
        foreach (is_array($data['cities']) ? $data['cities'] : [] as $cityId) {
            if (is_int($cityId) || is_string($cityId)) {
                $cityIds[] = $cityId;
            }
        }
        $locationIds = [];
        if (is_array($data['locations'] ?? null)) {
            foreach ($data['locations'] as $locationId) {
                if (is_int($locationId) || is_string($locationId)) {
                    $locationIds[] = $locationId;
                }
            }
        }
        $locationFilter = $locationIds === [] ? null : $locationIds;
        $startUtc = CarbonImmutable::instance($start)->utc();
        $query = new CalendarQuery(
            start: $startUtc,
            end: CarbonImmutable::instance($end)->addSecond()->utc(),
            sourceTypes: ['service'],
            cityIds: $cityIds,
            visibilities: [CalendarEntryVisibility::PUBLIC],
            locationIds: $locationFilter,
        );
        $eventQuery = app(CalendarEventQueryService::class);
        $displayableAt = CarbonImmutable::instance($start);
        $events = $eventQuery->occurrences(
            $query,
            CalendarAccessContext::guest(),
            displayableAt: $displayableAt,
        );
        $groupedEvents = Announcements::expandMultiDayEvents($events)
            ->groupBy(static function (Occurence $item): string {
                return $item->start->format('Y-m-d');
            });

        $reference = Carbon::instance($start);
        $ads = app(AdScheduleService::class);
        $featuredQuery = new CalendarQuery(
            start: $startUtc,
            end: CarbonImmutable::instance($start)->addYear()->utc(),
            sourceTypes: ['service'],
            cityIds: $cityIds,
            visibilities: [CalendarEntryVisibility::PUBLIC],
            locationIds: $locationFilter,
        );
        $featuredEvents = $eventQuery->occurrences(
            $featuredQuery,
            CalendarAccessContext::guest(),
            occurrenceFilter: static function (Occurence $occurrence) use ($ads, $reference): bool {
                if (! $occurrence->end instanceof Carbon || $occurrence->end->lt($reference)) {
                    return false;
                }

                return $ads->hasRunningAt($occurrence, 'newsletter', $reference);
            },
            displayableAt: $displayableAt,
        );

        $html = View::make('reports.newsletter.html', [
            'events' => $groupedEvents,
            'data' => $data,
            'start' => $start,
            'end' => $end,
            'featuredEvents' => $featuredEvents,
        ])->render();

        return Inertia::render('Report/Newsletter/Render', compact('html'));

    }
}
