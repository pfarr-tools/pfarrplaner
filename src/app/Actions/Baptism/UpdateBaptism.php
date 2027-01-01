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

namespace App\Actions\Baptism;

use App\Actions\AbstractUpdateAction;
use App\Architecture\ModuleRegistry;
use App\Contracts\Baptism\UpdatesBaptisms;
use App\Events\Models\Baptism\UpdatedBaptism;
use App\Events\ServiceUpdated;
use App\Models\People\User;
use App\Models\Rites\Baptism;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Aktualisiert die Daten einer Taufe.
 *
 * Die Eingaben werden normalisiert, validiert und gespeichert. Ist ein
 * Gottesdienst zugeordnet, wird ein ServiceUpdated-Ereignis ausgelöst.
 */
class UpdateBaptism extends AbstractUpdateAction implements UpdatesBaptisms
{
    use NormalizesBaptismData;

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, Baptism $baptism, array $input): Baptism
    {
        Gate::forUser($user)->authorize('update', $baptism);

        $input = $this->prepareInputForValidation(array_merge($baptism->only($baptism->getFillable()), $input));
        /** @var int|string|null $cityId */
        $cityId = $input['city_id'] ?? null;
        $this->authorizeCityWriteAccess($user, $cityId);
        /** @var array<string, mixed> $validated */
        $validated = Validator::make($input, app(ModuleRegistry::class)->validationRulesFor(Baptism::class))->validateWithBag('updateBaptism');

        $this->transaction(function () use ($baptism, $validated): void {
            $baptism->update($this->normalizeValidatedInput($validated));
        });
        if ($baptism->service !== null) {
            ServiceUpdated::dispatch($baptism->service, $baptism->service->participants);
        }

        UpdatedBaptism::dispatch($user, $baptism);

        return $baptism;
    }
}
