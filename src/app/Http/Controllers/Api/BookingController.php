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

use App\Actions\AbstractAction;
use App\Models\Seating\Booking;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Handles CRUD requests for Booking records.
 *
 * @extends AbstractApiCRUDController<Booking>
 */
class BookingController extends AbstractApiCRUDController
{
    protected string $modelClass = Booking::class;

    /**
     * Erfordert einen angemeldeten Benutzer für alle Booking-Endpunkte.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Löscht eine Sitzplatzbuchung über die zugehörige Delete-Action.
     *
     * Die Buchung wird anhand der Anfrage und der übergebenen ID ermittelt.
     * Fehlt der Action das Delete-Vertragsmethoden-Set, bricht der Endpunkt mit
     * HTTP 500 ab.
     *
     * @param  Request  $request  Anfrage mit dem angemeldeten Benutzer.
     * @param  mixed  $modelId  ID der zu löschenden Buchung.
     * @return Response Antwort ohne Inhalt.
     */
    public function destroy(Request $request, $modelId)
    {
        $model = $this->getSingleModel($request, $modelId);
        /** @var AbstractAction $deleter */
        $deleter = app($this->module()->contract('delete'));
        if (! method_exists($deleter, 'delete')) {
            abort(500);
        }
        $deleter->delete($request->user(), $model);

        return response()->noContent();
    }
}
