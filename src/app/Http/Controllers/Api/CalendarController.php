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

use App\Http\Controllers\Controller;
use App\Http\Resources\Calendar\CalendarMonthServiceResource;
use App\Http\Resources\Calendar\CalendarServiceResource;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\CalendarService;
use App\Services\CalendarWebQueryService;
use App\Services\RedirectorService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Provides calendar data and individual service representations.
 */
class CalendarController extends Controller
{
    /** Configure API authentication middleware. */
    public function __construct()
    {
        $this->middleware('auth:sanctum,api')->except('navigate');
    }

    /**
     * Provide basic calendar data for a given date
     *
     * @param  string  $date  Month in YYYY-MM format.
     * @return JsonResponse
     */
    public function month(string $date)
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $month = Carbon::parse($date.'-01 0:00:00');
        RedirectorService::setReturnRoute(route('calendar', $month->format('Y-m')));

        return response()->json(CalendarService::buildMonthPayload($month, $user));
    }

    /**
     * Return one visible service representation.
     *
     * @param  Service  $service  Requested service.
     * @return CalendarMonthServiceResource|CalendarServiceResource Service data.
     */
    public function service(Service $service)
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        abort_unless(
            $user->visibleCities()->whereKey($service->city_id)->exists(),
            404
        );

        return request()->boolean('compact')
            ? new CalendarMonthServiceResource($service)
            : new CalendarServiceResource($service);
    }

    /**
     * Get services for a specific city and month
     *
     * @param  City  $city  City whose services are returned.
     * @param  string  $date  Month in YYYY-MM format.
     * @param  CalendarWebQueryService  $calendarQueries  Central calendar query adapter.
     * @return JsonResponse
     */
    public function city(City $city, string $date, CalendarWebQueryService $calendarQueries)
    {
        $month = Carbon::parse($date.'-01 0:00:00');
        if ((int) $month->format('Ym') < 201801) {
            abort(404);
        }
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $services = $calendarQueries->buildCityMonthServices($city, $month, $user)
            ->groupBy('keyDate');

        return response()->json($services);
    }

    /**
     * Get services for the quick-pick calendar
     *
     * @param  string  $date  Day in d.m.Y format.
     * @param  CalendarWebQueryService  $calendarQueries  Central calendar query adapter.
     * @return JsonResponse
     */
    public function quickPick(string $date, CalendarWebQueryService $calendarQueries)
    {
        $parsedDate = Carbon::createFromFormat('d.m.Y', $date);
        abort_unless($parsedDate instanceof Carbon, 404);
        $parsedDate->setTime(0, 0, 0);
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $services = $calendarQueries->buildQuickPickServices($parsedDate, $user);

        return response()->json($services);
    }
}
