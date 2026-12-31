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

use App\Calendar\Services\RecurrenceExceptionService;
use App\Http\Controllers\Controller;
use App\Models\Calendar\Occurence;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * API-Controller für einzelne Vorkommnisse wiederkehrender Termine.
 *
 * Ermöglicht das Entfernen eines einzelnen Termins aus einer Serie, ohne die
 * übrigen Vorkommnisse zu verändern.
 */
class OccurenceController extends Controller
{
    /**
     * Erfordert ein Sanctum- bzw. Legacy-API-Token für alle Endpunkte.
     *
     * @return void
     */
    public function __construct(private readonly RecurrenceExceptionService $exceptions)
    {
        $this->middleware('auth:sanctum,api');
    }

    /**
     * Delete a single occurrence from a recurring event.
     *
     * @return JsonResponse
     */
    public function destroy(Occurence $occurence)
    {
        Gate::authorize('update', $occurence->event);
        $event = $occurence->event;
        if ($event !== null && $occurence->start instanceof Carbon) {
            $this->exceptions->cancelOccurrence($event, $occurence->start, $occurence->end);
        }
        $occurence->delete();

        return response()->json([]);
    }
}
