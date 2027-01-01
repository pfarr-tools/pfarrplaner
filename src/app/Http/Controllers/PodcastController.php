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

namespace App\Http\Controllers;

use App\Calendar\Data\CalendarAccessContext;
use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Services\CalendarEventQueryService;
use App\Models\Places\City;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Class PodcastController
 */
class PodcastController extends Controller
{
    /**
     * @param  string  $cityName  City name from the route.
     * @return Response
     */
    public function podcast(Request $request, string $cityName)
    {
        $city = City::where('name', $cityName)->first();
        if ($city === null) {
            abort(404);
        }

        $cityId = $city->getKey();
        $services = is_int($cityId) || is_string($cityId)
            ? app(CalendarEventQueryService::class)->services(
                new CalendarQuery(
                    start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
                    end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
                    sourceTypes: ['service'],
                    cityIds: [$cityId],
                    visibilities: [CalendarEntryVisibility::PUBLIC],
                ),
                CalendarAccessContext::guest(),
                filter: static function (Service $service): bool {
                    $recordingUrl = $service->getAttribute('recording_url');

                    return $service->event_class === 'service'
                        && is_string($recordingUrl)
                        && $recordingUrl !== '';
                },
            )
            : new Collection;

        return response()->view('podcasts.podcast', compact('city', 'services'))
            ->header('Content-Type', 'text/xml');
    }
}
