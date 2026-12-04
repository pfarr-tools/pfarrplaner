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
use App\Reports\AbstractReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API controller for report steps. */
class ReportsController extends Controller
{
    /**
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth:sanctum,api');
    }

    /**
     * Call a report step and return its response.
     *
     * @param  string  $report  Report key used to resolve the report class.
     * @param  string  $step  Step method name to call on the report.
     * @return JsonResponse Response produced by the report step.
     */
    public function step(Request $request, $report, $step)
    {
        $reportClass = 'App\\Reports\\'.ucfirst($report).'Report';
        if (! class_exists($reportClass)) {
            abort(404);
        }
        /** @var AbstractReport $reportInstance Berichtsinstanz mit dem angeforderten Schritt. */
        $reportInstance = new $reportClass;
        if (! method_exists($reportInstance, $step)) {
            abort(404);
        }

        /** @var JsonResponse $response */
        $response = $reportInstance->$step($request);

        return $response;
    }
}
