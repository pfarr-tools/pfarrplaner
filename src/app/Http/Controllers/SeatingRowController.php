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

use App\Models\Location;
use App\Models\Seating\SeatingRow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Handles CRUD requests for SeatingRow records.
 *
 * @extends AbstractCRUDController<SeatingRow>
 */
class SeatingRowController extends AbstractCRUDController
{
    protected string $modelClass = SeatingRow::class;

    /**
     * Füllt eine neue Sitzreihe mit Standardwerten und einem Sitzabschnitt vor.
     *
     * Der erste Sitzabschnitt des Kirchorts aus der Route wird als
     * seating_section_id übernommen. Hat der Kirchort keinen Abschnitt, bricht
     * die Anfrage mit HTTP 404 ab.
     *
     * @param  Request  $request  Anfrage mit dem Kirchort in der Route.
     * @return array<string, mixed> Vorbelegte Felder der neuen Sitzreihe.
     */
    protected function preFillNewModel(Request $request): array
    {
        /** @var Location $location */
        $location = $request->route('location');
        $section = $location->seatingSections()->first();
        abort_unless($section !== null, 404);

        return [
            'title' => '',
            'seats' => 1,
            'split' => '',
            'divides_into' => 1,
            'spacing' => 0,
            'color' => '',
            'seating_section_id' => $section->id,
        ];
    }

    /**
     * Ergänzt die Editor-Daten um den zugehörigen Kirchort.
     *
     * Bei einer vorhandenen Sitzreihe wird der Kirchort über ihren
     * Sitzabschnitt ermittelt, sonst direkt aus der Route gelesen.
     *
     * @param  Request  $request  Anfrage mit dem Kirchort in der Route.
     * @param  SeatingRow|null  $model  Zu bearbeitende Sitzreihe oder null.
     * @return array<string, mixed> Editor-Daten mit dem Schlüssel location.
     */
    protected function getResourcesForEditor(Request $request, $model = null): array
    {
        $data = parent::getResourcesForEditor($request, $model);
        $data['location'] = $model !== null ? $model->seatingSection?->location : $request->route('location');

        return $data;
    }

    /**
     * Leitet zum Sitzplan-Reiter des Kirchorts zurück.
     */
    protected function redirectAfterAction(string $verb, mixed $result = null, ?Model $model = null): string
    {
        $row = $model instanceof SeatingRow ? $model : ($result instanceof SeatingRow ? $result : null);
        $locationId = $row?->seatingSection?->getAttribute('location_id');

        return $locationId !== null
            ? route('admin.location.edit', ['modelId' => $locationId, 'tab' => 'seating'])
            : parent::redirectAfterAction($verb, $result, $model);
    }
}
