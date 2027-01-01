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
use App\Models\Seating\SeatingSection;
use App\Seating\RowBasedSeatingModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Handles CRUD requests for SeatingSection records.
 *
 * @extends AbstractCRUDController<SeatingSection>
 */
class SeatingSectionController extends AbstractCRUDController
{
    protected string $modelClass = SeatingSection::class;

    /**
     * Füllt einen neuen Sitzabschnitt mit dem Kirchort aus der Route vor.
     *
     * Als Sitzmodell wird standardmäßig das reihenbasierte Modell gewählt.
     *
     * @param  Request  $request  Anfrage mit dem Kirchort in der Route.
     * @return array<string, mixed> Vorbelegte Felder des neuen Sitzabschnitts.
     */
    protected function preFillNewModel(Request $request): array
    {
        /** @var Location $location */
        $location = $request->route('location');

        return [
            'location_id' => $location->id,
            'title' => '',
            'seating_model' => RowBasedSeatingModel::class,
            'priority' => 1,
            'color' => '',
        ];
    }

    /**
     * Leitet zum Sitzplan-Reiter des Kirchorts zurück.
     */
    protected function redirectAfterAction(string $verb, mixed $result = null, ?Model $model = null): string
    {
        $section = $model instanceof SeatingSection ? $model : ($result instanceof SeatingSection ? $result : null);
        $locationId = $section?->getAttribute('location_id');

        return $locationId !== null
            ? route('admin.location.edit', ['modelId' => $locationId, 'tab' => 'seating'])
            : parent::redirectAfterAction($verb, $result, $model);
    }
}
