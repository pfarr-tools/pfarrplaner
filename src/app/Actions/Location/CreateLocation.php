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

use App\Actions\AbstractCreateAction;
use App\Contracts\Location\CreatesLocations;
use App\Events\Models\Location\CreatedLocation;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Legt einen neuen Veranstaltungsort einer Kirchengemeinde an.
 *
 * Die Eingaben werden validiert, die Kirchengemeinde ermittelt und die
 * Anlege-Berechtigung für sie geprüft. Nach dem Speichern wird ein
 * CreatedLocation-Ereignis ausgelöst.
 */
class CreateLocation extends AbstractCreateAction implements CreatesLocations
{
    /** @var City */
    protected $city;

    /**
     * Get the return route
     */
    public function redirectTo(): string
    {
        return route('admin.city.edit', ['modelId' => $this->city->id, 'tab' => 'locations']);
    }

    /**
     * Create a new location
     *
     * @param  array<string, mixed>  $input
     * @return Location
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function create(User $user, array $input)
    {
        /** @var array{city_id: int|string, ...} $input */
        $input = Validator::make($input, Location::$validationRules)->validateWithBag('createLocation');
        $this->city = City::findOrFail((int) $input['city_id']);
        Gate::forUser($user)->authorize('create', [Location::class, $this->city]);
        $location = Location::create($input);
        CreatedLocation::dispatch($user, $location);
        $this->messages = ['success' => 'Der neue Ort wurde gespeichert.'];

        return $location;

    }
}
