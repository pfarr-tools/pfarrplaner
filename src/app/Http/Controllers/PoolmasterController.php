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

use App\Models\Leave\Poolmaster;
use App\Models\People\User;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Handles CRUD requests for Poolmaster records.
 *
 * @extends AbstractCRUDController<Poolmaster>
 */
class PoolmasterController extends AbstractCRUDController
{
    protected string $modelClass = Poolmaster::class;

    /**
     * Liefert die Daten für den Poolmaster-Editor.
     *
     * Der Benutzer wird aus der Anfrage oder dem vorhandenen Modell ermittelt;
     * ohne Benutzer bricht die Anfrage mit HTTP 404 ab. Jahr und Monat für die
     * Monatsansicht stammen aus der Anfrage oder vom aktuellen Datum.
     *
     * @param  Request  $request  Anfrage mit den optionalen Parametern user, year und month.
     * @param  Poolmaster|null  $model  Zu bearbeitender Poolmaster oder null.
     * @return array<string, mixed> Daten mit date, user und pools.
     */
    protected function getResourcesForEditor(Request $request, $model = null): array
    {
        $user = $request->input('user', $model !== null ? $model->user_id : null);
        if (! (bool) $user) {
            abort(404);
        }

        $user = User::query()->whereKey($user)->firstOrFail();
        $pools = $user->pools;

        $year = $request->input('year', Carbon::now()->year);
        $month = $request->input('month', Carbon::now()->month);
        $date = Carbon::parse(sprintf(
            '%s-%s-01',
            is_scalar($year) ? $year : Carbon::now()->year,
            is_scalar($month) ? $month : Carbon::now()->month,
        ))->startOfMonth();

        return compact('date', 'user', 'pools');
    }
}
