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

namespace App\Actions\Location;

use App\Actions\AbstractDeleteAction;
use App\Contracts\Location\DeletesLocations;
use App\Events\Models\Location\DeletedLocation;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht einen Veranstaltungsort einer Kirchengemeinde.
 *
 * Die Löschberechtigung wird geprüft und die zugehörige Kirchengemeinde für
 * die Zielroute ermittelt; fehlt sie, bricht die Aktion mit HTTP 404 ab. Das
 * Löschen wird von einem DeletedLocation-Ereignis begleitet.
 */
class DeleteLocation extends AbstractDeleteAction implements DeletesLocations
{
    /** @var City */
    protected $city;

    /**
     * Get return route
     */
    public function redirectTo(): string
    {
        return route('admin.city.edit', ['modelId' => $this->city->id, 'tab' => 'locations']);
    }

    /**
     * Delete a location
     *
     * @return Location|bool|null
     *
     * @throws AuthorizationException
     */
    public function delete(User $user, Location $location)
    {
        Gate::forUser($user)->authorize('delete', $location);
        $city = $location->city;
        abort_unless($city instanceof City, 404);
        $this->city = $city;
        DeletedLocation::dispatch($user, $location);
        $this->messages = ['success' => 'Der Ort wurde gelöscht.'];

        return $location->delete();

    }
}
