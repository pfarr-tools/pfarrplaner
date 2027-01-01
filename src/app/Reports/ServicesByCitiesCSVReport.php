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
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Exportiert Gottesdienste mehrerer Kirchengemeinden als CSV-Datei.
 *
 * Der Bericht bietet eine Inertia-Auswahl für Gemeinden und Zeitraum und
 * gibt die passenden Gottesdienste gruppiert nach Datum aus; verborgene
 * Gottesdienste bleiben unberücksichtigt.
 */
class ServicesByCitiesCSVReport extends AbstractCSVReport
{
    public const FILE_TITLE = 'Gottesdienste';

    public const FILE_SIGNATURE = '50.0';

    /**
     * @var string
     */
    public $title = 'Gottesdienste nach Kirchengemeinden';

    /**
     * @var string
     */
    public $description = 'Gibt alle Gottesdienste in einem bestimmten Kirchengemeinden für einen bestimmten Zeitraum aus.';

    protected $inertia = true;

    /**
     * @return Response
     */
    public function setup()
    {
        $cities = $this->authenticatedUser()->cities;

        return Inertia::render('Report/ServicesByCitiesCSV/Setup', compact('cities'));
    }

    /**
     * Erzeugt die CSV-Datei mit Gottesdiensten der gewählten Kirchengemeinden.
     *
     * Der Zeitraum und die Gemeinden werden aus der Anfrage validiert. Die
     * Ausgabe enthält Datum und Gottesdienste, wobei auf Wunsch der vollständige
     * Ort mit Kirchengemeinde angezeigt wird. Das Datum wird im deutschen Format
     * für die Zeitzone Europe/Berlin ausgegeben.
     *
     * @return BinaryFileResponse CSV-Download.
     */
    public function render(Request $request)
    {
        $data = $request->validate(
            [
                'start' => 'required|date',
                'end' => 'required|date',
                'cities.*' => 'exists:cities,id',
                'full_location' => 'boolean',
            ]
        );
        /** @var array{start: string, end: string, cities: array<int, int>, full_location?: bool} $data */
        $start = Carbon::parse($data['start']);
        $end = Carbon::parse($data['end']);
        $cities = City::whereIn('id', $data['cities'])->get();

        Carbon::setLocale('de');
        /** @var string $cityNames */
        $cityNames = $cities->pluck('name')->join(' ');

        $services = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::instance($start)->startOfDay()->utc(),
                end: CarbonImmutable::instance($end)->endOfDay()->addSecond()->utc(),
                sourceTypes: ['service'],
                cityIds: array_values(array_map('intval', $data['cities'])),
                visibilities: [CalendarEntryVisibility::PUBLIC],
            ),
            CalendarAccessContext::guest(),
            filter: static fn (Service $service): bool => $service->event_class === 'service',
            displayableAt: CarbonImmutable::now(),
        )->groupBy(function (Service $service): string {
            return $service->trueDate()->format('Y-m-d');
        });

        return $this->csv(
            FileNameService::make(
                self::FILE_TITLE.' '.$cityNames,
                null,
                static::FILE_SIGNATURE,
                [$start, $end]
            ),
            $services,
            [
                'Datum' => function (array $item): string {
                    /** @var array<int, Service> $item */
                    /** @var Carbon $date */
                    $date = $item[0]->date;

                    return $date->setTimezone('Europe/Berlin')->isoFormat('dddd, DD. MMMM');
                },
                'Gottesdienste' => function (array $item) use ($data): string {
                    /** @var array<int, Service> $item */
                    $records = [];
                    foreach ($item as $service) {
                        /** @var string $location */
                        $location = ($data['full_location'] ?? false)
                            ? $service->locationTextWithCity
                            : $service->locationText();
                        $records[] = $service->timeText(true, ':', false, false, true)
                            .'  '.$location
                            .($service->titleText() != 'GD' ? "\n                ".$service->titleText(false, true) : '');
                    }

                    return implode("\n", $records);
                },
            ]
        );
    }
}
