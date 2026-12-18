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
 * Date: 05.08.2019
 * Time: 17:57
 */

namespace App\Http\Controllers;

use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Class EmbedController
 */
class EmbedController extends Controller
{
    /**
     * @return void
     */
    public function __construct()
    {
        $this->middleware('cors');
        $this->middleware('auth')->only('embedUserVacations');
    }

    /**
     * Return a table of services for specific locations
     *
     * @param  Request  $request  Request
     * @param  string  $ids  comma-separated location ids
     * @param  int  $limit  Limit (optional)
     * @return Application|Factory|View
     */
    public function embedByLocations(Request $request, $ids, $limit = 10)
    {
        $idList = explode(',', $ids);
        $title = $request->has('title') ? $request->input('title') : '';
        $services = Service::with('location')
            ->startingFrom(Carbon::now()->setTime(0, 0, 0))
            ->whereIn('location_id', $idList)
            ->where('hidden', '!=', 1)
            ->ordered()
            ->limit($limit)
            ->get();

        return view('embed.services.table', [
            'services' => $services,
            'ids' => $idList,
            'title' => $title,
            'id' => uniqid(),
        ]);
    }

    /**
     * Return a table of services for specific cities
     *
     * @param  Request  $request  Request
     * @param  string  $ids  comma-separated location ids
     * @param  int  $limit  Limit (optional)
     * @return Application|Factory|View
     */
    public function embedByCities(Request $request, $ids, $limit = 10)
    {
        $idList = explode(',', $ids);
        $title = $request->has('title') ? $request->input('title') : '';
        $withStreaming = $request->input('withStreaming', false);
        $services = Service::with(['location', 'participants'])
            ->where('event_class', 'service')
            ->inCities($idList)
            ->notHidden()
            ->startingFrom(Carbon::now()->setTime(0, 0, 0))
            ->doesntHave('funerals')
            ->doesntHave('weddings')
            ->ordered()
            ->limit($limit)
            ->get();

        $id = uniqid();

        return view('embed.services.table', [
            'services' => $services,
            'ids' => $idList,
            'title' => $title,
            'withStreaming' => $withStreaming,
            'id' => $id,
        ]);
    }

    /**
     * Return a table of childrens-church services for specific cities
     *
     * @param  Request  $request  Request
     * @param  string  $ids  comma-separated location ids
     * @param  int  $limit  Limit (optional)
     * @return Response
     */
    public function embedCCByCities(Request $request, $ids, $limit = 5)
    {
        $idList = explode(',', $ids);
        $title = $request->has('title') ? $request->input('title') : '';
        $services = Service::with('location', 'baptisms')
            ->notHidden()
            ->startingFrom(Carbon::now('Europe/Berlin')->setTime(0, 0, 0))
            ->where('cc', true)
            ->inCities($idList)
            ->ordered()
            ->limit($limit)
            ->get();

        return response()
            ->view('embed.services.ccTable', ['services' => $services, 'ids' => $idList, 'title' => $title]);
    }

    /**
     * Return a table of upcoming vacations and replacements for a specific user.
     *
     * @param  Request  $request  Request
     * @param  User  $user  User whose absences and replacements are shown.
     * @return Response
     */
    public function embedUserVacations(Request $request, User $user)
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->can('editAbsences', $user), 403);
        $start = Carbon::now();
        $end = (clone $start)->addWeek();
        // $vacations = Vacations::getByPeriodAndUser($start, $end, $user);
        $vacations = Absence::with('replacements')->byUserAndPeriod($user, $start, $end)->get();

        return response()
            ->view('embed.user.vacations', compact('user', 'vacations'));
    }

    /**
     * Return a table of baptismal services for specific cities.
     *
     * @param  Request  $request  Request
     * @param  User  $user  Authenticated user.
     * @param  string  $ids  comma-separated city ids
     * @param  int  $limit
     * @param  int  $maxBaptisms
     * @return Application|Factory|View
     */
    public function embedByBaptismalServices(Request $request, User $user, $ids, $limit = 10, $maxBaptisms = 0)
    {
        $idList = explode(',', $ids);
        $title = $request->has('title') ? $request->input('title') : '';
        $services = Service::with('location', 'baptisms')
            ->startingFrom(Carbon::now('Europe/Berlin')->setTime(0, 0, 0))
            ->where('baptism', true)
            ->inCities($idList)
            ->ordered()
            ->limit($limit)
            ->get();

        return view('embed.services.baptismalServices', [
            'services' => $services,
            'ids' => $idList,
            'title' => $title,
            'maxBaptisms' => $maxBaptisms,
        ]);
    }

    /**
     * Render the embed report selected by the given report key.
     *
     * @param  Request  $request  Request
     * @param  string  $report  Report key used to resolve the embed report class.
     * @return mixed
     */
    public function embedReport(Request $request, $report)
    {
        $reportClass = 'App\\Reports\\Embed'.ucfirst($report).'Report';
        if (! class_exists($reportClass)) {
            abort(404);
        }
        $reportObject = new $reportClass;
        abort_unless(method_exists($reportObject, 'embed'), 404);

        return $reportObject->embed($request);
    }
}
