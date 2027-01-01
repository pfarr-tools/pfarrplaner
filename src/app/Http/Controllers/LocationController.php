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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Verwaltet Kirchorte über die generische CRUD-Basis.
 *
 * Ergänzt das Anlageformular um die Gemeinde aus der Anfrage und den Editor
 * um alternative Kirchorte und die Sitzreihen des Ortes.
 *
 * @extends AbstractCRUDController<Location>
 */
class LocationController extends AbstractCRUDController
{
    /**
     * {@inheritDoc}
     */
    protected string $modelClass = Location::class;

    /**
     * LocationController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Füllt einen neuen Kirchort mit der Gemeinde aus der Anfrage vor.
     *
     * @param  Request  $request  Anfrage mit dem optionalen Parameter city.
     * @return array<string, mixed> Vorbelegte Felder des neuen Kirchorts.
     */
    protected function preFillNewModel(Request $request): array
    {
        $data = parent::preFillNewModel($request);
        $data['city_id'] = $request->input('city') ?? null;

        return $data;
    }

    /**
     * {@inheritDoc}
     */
    protected function getResourcesForEditor(Request $request, $model = null): array
    {
        $data = parent::getResourcesForEditor($request, $model);
        $data['alternateLocations'] = $model !== null ? ($model->city->locations ?? collect())->where('id', '!=', $model->id) : [];
        $data['seatingRows'] = $model !== null ? SeatingRow::with('seatingSection')
            ->whereHas('seatingSection', function (Builder $q) use ($model) {
                $q->where('location_id', $model->id);
            })->get() : [];

        return $data;
    }

    /**
     * Leitet zum Orts-Reiter der Kirchengemeinde zurück.
     */
    protected function redirectAfterAction(string $verb, mixed $result = null, ?Model $model = null): string
    {
        $location = $model instanceof Location ? $model : ($result instanceof Location ? $result : null);
        $cityId = $location?->getAttribute('city_id');

        return $cityId !== null
            ? route('admin.city.edit', ['modelId' => $cityId, 'tab' => 'locations'])
            : parent::redirectAfterAction($verb, $result, $model);
    }
}
