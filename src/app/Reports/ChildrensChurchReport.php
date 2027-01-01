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
use App\Models\Places\City;
use App\Models\Service;
use App\Services\FileNameService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Class ChildrensChurchReport
 */
class ChildrensChurchReport extends AbstractPDFDocumentReport
{
    public const FILE_SIGNATURE = '50.8';

    public const FILE_TITLE = 'Kinderkirche';

    /**
     * @var string
     */
    public $title = 'Programm für die Kinderkirche';

    /**
     * @var string
     */
    public $group = 'Listen';

    /**
     * @var string
     */
    public $description = 'Übersicht aller Termine der Kinderkirche mit Themen und Mitarbeitern';

    protected $inertia = true;

    /**
     * @return Response
     */
    public function setup()
    {
        $cities = $this->authenticatedUser()->cities;

        return Inertia::render('Report/ChildrensChurch/Setup', compact('cities'));
    }

    /**
     * @return mixed
     */
    public function render(Request $request)
    {
        $data = $request->validate(
            [
                'city' => 'required',
                'start' => 'required|date',
                'end' => 'required|date',
            ]
        );
        /** @var array{city: int|string, start: string, end: string} $data */
        $listStart = Carbon::parse($data['start'])->startOfDay();
        $listEnd = Carbon::parse($data['end'])->endOfDay();
        $datesStart = $this->requireParsedDate(Carbon::createFromFormat('d.m.Y', $data['start']))->subWeek();
        $datesEnd = $this->requireParsedDate(Carbon::createFromFormat('d.m.Y', $data['end']));
        $rangeStart = $datesStart->lessThan($listStart) ? $datesStart : $listStart;
        $rangeEnd = $datesEnd->greaterThan($listEnd) ? $datesEnd : $listEnd;
        $cityId = is_int($data['city']) || is_string($data['city']) ? $data['city'] : (string) $data['city'];
        $allServices = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::instance($rangeStart)->startOfDay()->utc(),
                end: CarbonImmutable::instance($rangeEnd)->endOfDay()->addSecond()->utc(),
                sourceTypes: ['service'],
                cityIds: [$cityId],
                visibilities: [CalendarEntryVisibility::PUBLIC],
            ),
            CalendarAccessContext::guest(),
            filter: static fn (Service $service): bool => $service->event_class === 'service'
                && (string) $service->city_id === (string) $cityId
                && (bool) $service->cc,
            displayableAt: CarbonImmutable::now(),
        );
        $serviceList = $allServices
            ->filter(static function (Service $service) use ($listStart, $listEnd): bool {
                $serviceDay = $service->trueDate()->format('Y-m-d');

                return $serviceDay >= $listStart->format('Y-m-d') && $serviceDay <= $listEnd->format('Y-m-d');
            })
            ->groupBy('key_date');
        /** @var Collection<int, string> $dates */
        $dates = $allServices
            ->filter(static function (Service $service) use ($datesStart, $datesEnd): bool {
                $serviceDay = $service->trueDate()->format('Y-m-d');

                return $serviceDay >= $datesStart->format('Y-m-d') && $serviceDay <= $datesEnd->format('Y-m-d');
            })
            ->map(static fn (Service $service): string => $service->trueDate()->format('Y-m-d'))
            ->unique()
            ->sort()
            ->values();

        $city = City::findOrFail((int) $data['city']);

        if (count($dates) > 0) {
            $minDate = $dates->min();
            $maxDate = $dates->max();
        } else {
            return redirect()->back()->with('error', 'In der gewählten Zeit findet kein Kindergottesdienst statt.');
        }

        /** @var string $cityName */
        $cityName = $city->name;

        return $this->sendToBrowser(
            FileNameService::make(
                self::FILE_TITLE.' '.$cityName,
                'pdf',
                static::FILE_SIGNATURE,
                now()),
            [
                'start' => $minDate,
                'end' => $maxDate,
                'city' => $city,
                'services' => $serviceList,
                'count' => count($dates),
            ],
            ['format' => 'A4']
        );
    }
}
