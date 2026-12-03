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

use App\Http\Resources\CityResource;
use App\Integrations\KonfiApp\KonfiAppIntegration;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * API-Controller für Gemeindedaten.
 *
 * Stellt die für den angemeldeten Benutzer sichtbaren Gemeinden und die
 * KonfiApp-Termintypen einer Gemeinde bereit.
 *
 * @extends AbstractApiCRUDController<City>
 */
class CityController extends AbstractApiCRUDController
{
    protected string $modelClass = City::class;

    /**
     * Liefert die für den angemeldeten Benutzer sichtbaren Gemeinden.
     *
     * Administratoren erhalten alle Gemeinden, alle anderen Benutzer nur die
     * ihnen zugeordneten. Ohne angemeldeten Benutzer endet die Anfrage mit 401.
     *
     * Die Antwort enthält ausschließlich die in CityResource freigegebenen
     * Felder; Integrationsgeheimnisse verlassen den Server nicht.
     *
     * @param  Request  $request  Anfrage mit dem angemeldeten Benutzer.
     * @return JsonResponse Liste der sichtbaren Gemeinden ohne Geheimnisse.
     *
     * @throws AuthorizationException Wenn die Ansicht nicht erlaubt ist.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', $this->modelClass);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $cities = $user->isAdmin ? City::all() : $user->cities()->get();

        return response()->json(
            $cities->map(fn (City $city): array => CityResource::make($city)->toArray($request))->values()->all()
        );
    }

    /**
     * @return JsonResponse
     *
     * @throws \Exception
     */
    public function konfiAppTypes(City $city)
    {
        $types = KonfiAppIntegration::isActive($city) ?
            KonfiAppIntegration::get($city)->listEventTypes() : [];

        return response()->json($types);
    }
}
