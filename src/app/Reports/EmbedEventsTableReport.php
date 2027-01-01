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

/**
 * Created by PhpStorm.
 * User: Christoph Fischer
 * Date: 02.11.2019
 * Time: 12:30
 */

namespace App\Reports;

use App\Calendar\Data\CalendarAccessContext;
use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Services\CalendarEventQueryService;
use App\Models\Calendar\Occurence;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Class EmbedEventsTableReport
 */
class EmbedEventsTableReport extends AbstractEmbedReport
{
    /**
     * @var string
     */
    public $title = 'Liste von aktuellen Veranstaltungen';

    /**
     * @var string
     */
    public $group = 'Website (Gemeindebaukasten)';

    /**
     * @var string
     */
    public $description = 'Erzeugt HTML-Code für die Einbindung einer Veranstaltungsliste in die Website der Gemeinde';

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

        return Inertia::render('Report/EmbedEventsTable/Setup', compact('cities'));
    }

    /**
     * @return Application|Factory|View|Response|string
     */
    public function render(Request $request)
    {
        /** @var array<string, mixed> $data Validierte Report-Parameter. */
        $data = $request->validate(
            [
                'cors-origin' => 'required|url',
                'cities.*' => 'required|int|exists:cities,id',
                'numDays' => 'required|int',
            ]
        );

        $cities = $data['cities'];
        $days = $request->input('numDays');
        $corsOrigin = $request->input('cors-origin');
        $report = $this->getKey();

        $url = route('report.embed', compact('report', 'days', 'cities', 'corsOrigin'));
        $randomId = uniqid();

        $html = \Illuminate\Support\Facades\View::make('reports.embedeventstable.render', compact('url', 'randomId'))
            ->render();
        $title = 'HTML-Code für eine Veranstaltungstabelle erstellen';

        return Inertia::render('Report/EmbedEventsTable/Render', compact('html', 'title'));
    }

    /**
     * @return \Illuminate\Contracts\View\View
     */
    public function embed(Request $request)
    {

        $rawCityIds = $request->input('cities', [$request->input('city')]);
        $cityIds = [];
        if (is_array($rawCityIds)) {
            foreach ($rawCityIds as $cityId) {
                if (is_int($cityId) || is_string($cityId)) {
                    $cityIds[] = $cityId;
                }
            }
        } elseif (is_int($rawCityIds) || is_string($rawCityIds)) {
            $cityIds[] = $rawCityIds;
        }
        if ($cityIds === []) {
            abort(404);
        }

        /** @var int|string $days Angeforderte Anzahl der Tage. */
        $days = $request->input('days', 8);

        $start = Carbon::now('Europe/Berlin')->startOfDay();
        $end = $start->copy()->addDays((int) $days)->endOfDay();
        $query = new CalendarQuery(
            start: CarbonImmutable::instance($start)->utc(),
            end: CarbonImmutable::instance($end)->addSecond()->utc(),
            sourceTypes: ['service'],
            cityIds: $cityIds,
            visibilities: [CalendarEntryVisibility::PUBLIC],
        );
        $events = app(CalendarEventQueryService::class)
            ->occurrences(
                $query,
                CalendarAccessContext::guest(),
                displayableAt: CarbonImmutable::instance($start),
            )
            ->groupBy(static function (Occurence $item): string {
                return $item->start->format('Ymd');
            });

        $randomId = uniqid();

        return $this->renderView(
            'embed',
            compact('start', 'days', 'cityIds', 'events', 'randomId')
        );
    }
}
