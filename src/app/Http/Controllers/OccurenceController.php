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

use App\Calendar\Services\RecurrenceExceptionService;
use App\Models\Calendar\Occurence;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Verwaltet einzelne Termine wiederkehrender Serien im Web-Frontend.
 *
 * Ermöglicht es, einen Termin als eigenständigen Gottesdienst abzulösen oder
 * nur diesen einen Termin aus der Serie zu entfernen. Beide Aktionen setzen
 * die Update-Berechtigung am zugehörigen Ereignis voraus.
 */
class OccurenceController extends Controller
{
    /**
     * Erfordert einen angemeldeten Benutzer für alle Endpunkte.
     *
     * @return void
     */
    public function __construct(private readonly RecurrenceExceptionService $exceptions)
    {
        $this->middleware('auth');
    }

    /**
     * Create a detached editable event from a single recurrence.
     *
     * @return RedirectResponse
     */
    public function editDecoupled(Occurence $occurence)
    {
        $event = $occurence->event;
        abort_unless($event !== null, 404);
        Gate::authorize('update', $event);
        $newEvent = $event->replicate()->fill([
            'rrule' => '',
            'date' => $occurence->start,
        ]);
        $newEvent->save();
        if ($occurence->start instanceof Carbon) {
            $this->exceptions->cancelOccurrence($event, $occurence->start, $occurence->end);
        }
        $occurence->delete();

        return redirect(route('service.edit', $newEvent->slug));
    }

    /**
     * Delete a single occurrence from a recurring event.
     *
     * @return RedirectResponse
     */
    public function destroy(Occurence $occurence)
    {
        $event = $occurence->event;
        abort_unless($event !== null && $event->date !== null, 404);
        Gate::authorize('update', $event);
        $date = $event->date;
        if ($occurence->start instanceof Carbon) {
            $this->exceptions->cancelOccurrence($event, $occurence->start, $occurence->end);
        }
        $occurence->delete();

        return redirect(route('calendar', $date->format('Y-m')));
    }
}
