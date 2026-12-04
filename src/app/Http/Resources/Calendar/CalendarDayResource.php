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

namespace App\Http\Resources\Calendar;

use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Services\LiturgyService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Ressource für einen einzelnen Kalendertag.
 *
 * Fasst liturgische Informationen, für den angemeldeten Nutzer sichtbare
 * Abwesenheiten und die Gottesdienste des Tages zusammen. Die Gottesdienste
 * werden bewusst per Rohabfrage statt über Eloquent-Beziehungen gelesen, damit
 * keine Beziehungen geladen werden; ohne angemeldeten Nutzer bleibt die
 * Abwesenheitsliste leer.
 */
class CalendarDayResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var string $dateValue */
        $dateValue = $this->resource;
        $date = Carbon::parse($dateValue);
        /** @var array<int, array{Bezeichnung: string, 'CSS-Farbe': string, Festkreis: string, Predigt: string}> $liturgy */
        $liturgy = LiturgyService::getLiturgyInfoByDate($date);

        // use raw query to avoid any relationships
        $services = DB::select('SELECT id, slug, date, city_id FROM services WHERE date(`date`) = ? AND event_class=\'service\' ORDER BY date', [$this->resource]);

        $actor = Auth::user();
        $absenceQuery = Absence::setEagerLoads([])->with('user', function (BelongsTo $query): void {
            /** @var Builder<User> $relationQuery */
            $relationQuery = $query->getQuery();
            $relationQuery->setEagerLoads([])->with([]);
        })->byPeriod($date, $date->copy()->endOfDay());
        if ($actor instanceof User) {
            $absenceQuery->visibleForUser($actor);
        } else {
            $absenceQuery->whereRaw('1 = 0');
        }
        $absences = $absenceQuery->showInCalendar()->get();

        return [
            'date' => $this->resource,
            'liturgy' => isset($liturgy[0]) ? [
                'title' => $liturgy[0]['Bezeichnung'],
                'litColor' => $liturgy[0]['CSS-Farbe'],
                'feastCircleName' => $liturgy[0]['Festkreis'],
                'perikope' => $liturgy[0]['Predigt'],
            ] : [],
            'absences' => CalendarAbsenceResource::collection($absences),
            'services' => new CalendarServiceIdCollectionResource($services),
        ];
    }
}
