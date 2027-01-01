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
 * Date: 06.08.2019
 * Time: 09:01
 */

namespace App\Reports;

use App\Calendar\Data\CalendarAccessContext;
use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Services\CalendarEventQueryService;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Class EmbedStreamingReport
 */
class EmbedStreamingReport extends AbstractEmbedReport
{
    /**
     * @var string
     */
    public $title = 'Streaming von Gottesdiensten';

    /**
     * @var string
     */
    public $group = 'Website (Gemeindebaukasten)';

    /**
     * @var string
     */
    public $description = 'Erzeugt HTML-Code für die Einbindung eines Streaming-Gottesdiensts in die Website der Gemeinde';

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

        return Inertia::render('Report/EmbedStreaming/Setup', compact('cities'));
    }

    /**
     * @return Application|Factory|View|Response|string
     */
    public function render(Request $request)
    {
        /** @var array<string, mixed> $data Validierte Report-Parameter. */
        $data = $request->validate(
            [
                'city' => 'required',
                'cors-origin' => 'required|url',
            ]
        );
        $data['url'] = route('embed.report', ['report' => 'streaming', 'city' => $data['city']]);
        $data['randomId'] = uniqid();
        $html = \Illuminate\Support\Facades\View::make('reports.embedstreaming.render', $data)->render();
        $title = 'HTML-Code für Gottesdienststreams erstellen';

        return Inertia::render('Report/EmbedStreaming/Render', compact('html', 'title'));
    }

    /**
     * @return Application|Factory|View
     */
    public function embed(Request $request)
    {
        if (! $request->has('city')) {
            abort(404);
        }
        $cityId = $request->input('city');
        $query = new CalendarQuery(
            start: CarbonImmutable::now()->startOfDay()->utc(),
            end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
            sourceTypes: ['service'],
            cityIds: is_int($cityId) || is_string($cityId) ? [$cityId] : [],
            visibilities: [CalendarEntryVisibility::PUBLIC],
        );
        $displayableAt = CarbonImmutable::now();
        $eventQuery = app(CalendarEventQueryService::class);
        $nextService = $eventQuery->services(
            $query,
            CalendarAccessContext::guest(),
            filter: static fn (Service $service): bool => $service->event_class === 'service'
                && (string) ($service->youtube_url ?? '') !== '',
            limit: 1,
            displayableAt: $displayableAt,
        )->first();
        $lastServices = $eventQuery->services(
            $query,
            CalendarAccessContext::guest(),
            filter: static fn (Service $service): bool => $service->event_class === 'service',
            descending: true,
            limit: 100,
            displayableAt: $displayableAt,
        );

        return view('reports.embedstreaming.embed', compact('nextService', 'lastServices'));
    }
}
