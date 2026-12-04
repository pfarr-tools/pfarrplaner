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

namespace App\Actions\Parish;

use App\Actions\AbstractUpdateAction;
use App\Contracts\Parish\UpdatesParishes;
use App\Events\Models\Parish\UpdatedParish;
use App\Models\Parish;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Ändert ein Pfarramt und importiert optional Straßendatensätze.
 *
 * Die Änderungsberechtigung und die zugehörige Kirchengemeinde werden geprüft,
 * die Eingaben gespeichert und ein UpdatedParish-Ereignis ausgelöst. Wurde CSV
 * übermittelt, werden die Straßenbereiche des Pfarramts neu importiert.
 */
class UpdateParish extends AbstractUpdateAction implements UpdatesParishes
{
    protected City $city;

    /**
     * Get return route
     */
    public function redirectTo(): string
    {
        return route('admin.city.edit', ['modelId' => $this->city->id, 'tab' => 'parishes']);
    }

    /**
     * Update a parish
     *
     * @param  array<string, mixed>  $input
     * @return Parish
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function update(User $user, Parish $parish, array $input)
    {
        Gate::forUser($user)->authorize('update', $parish);
        /** @var array<string, mixed> $input */
        $input = Validator::make($input, Parish::$validationRules)->validateWithBag('updateParish');
        $city = $parish->owningCity;
        abort_unless($city instanceof City, 404);
        $this->city = $city;
        $parish->update($input);
        UpdatedParish::dispatch($user, $parish);

        // import street ranges from csv
        /** @var string $csv */
        $csv = request()->input('csv', '');
        if ($csv !== '') {
            $ctr = $parish->importStreetsFromCSV($user, $csv);
        }

        $this->messages = ['success' => 'Das Pfarramt wurde geändert. '
                                        .(isset($ctr) ? $ctr.' Straßendatensätze wurden importiert.' : '')];

        return $parish;
    }
}
