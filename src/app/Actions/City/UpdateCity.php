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

namespace App\Actions\City;

use App\Actions\AbstractUpdateAction;
use App\Contracts\City\UpdatesCities;
use App\Events\Models\City\UpdatedCity;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Ändert die Stammdaten einer Kirchengemeinde und ihrer Bereiche.
 *
 * Die Eingaben werden validiert, gespeichert und die abgeleiteten
 * Kindereinträge aktualisiert. Nach dem Aktualisieren des Modells wird ein
 * UpdatedCity-Ereignis ausgelöst.
 */
class UpdateCity extends AbstractUpdateAction implements UpdatesCities
{
    /**
     * Gibt die Übersicht der Kirchengemeinden zurück.
     */
    public function redirectTo(): string
    {
        return City::getSingleRoute('web', 'index');
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function update(User $user, City $city, array $input): City
    {
        Gate::forUser($user)->authorize('update', $city);
        /** @var array<string, mixed> $input */
        $input = Validator::make($input, City::$validationRules)->validateWithBag('updateCity');
        $city = $this->transaction(function () use ($city, $input): City {
            $city->update($input);
            $city->setChildrenFromInput($input);
            $city->refresh();

            return $city;
        });
        UpdatedCity::dispatch($user, $city);
        $this->messages = ['success' => 'Die Kirchengemeinde wurde geändert.'];

        return $city;

    }
}
