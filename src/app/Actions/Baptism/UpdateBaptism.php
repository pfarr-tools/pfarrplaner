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
use App\Contracts\Baptism\UpdatesBaptisms;
use App\Events\Models\Baptism\UpdatedBaptism;
use App\Events\ServiceUpdated;
use App\Models\People\User;
use App\Models\Rites\Baptism;
use App\Models\Service;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Aktualisiert die Daten einer Taufe und die zugehörige Zielroute.
 *
 * Die Eingaben werden normalisiert, validiert und gespeichert. Ist ein
 * Gottesdienst zugeordnet, wird ein ServiceUpdated-Ereignis ausgelöst und die
 * Zielroute auf dessen Bearbeitungsseite gesetzt.
 */
class UpdateBaptism extends AbstractUpdateAction implements UpdatesBaptisms
{
    use NormalizesBaptismData;

    protected string $redirectUrl = '';

    /**
     * Gibt die gemerkte Zielroute oder die Startseite zurück.
     *
     * Bei einem zugeordneten Gottesdienst verweist die Route auf dessen
     * Bearbeitungsseite mit dem Reiter für Riten.
     */
    public function redirectTo(): string
    {
        return $this->redirectUrl ?: route('home');
    }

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
        $validated = Validator::make($input, Baptism::$validationRules)->validateWithBag('updateBaptism');

        $this->transaction(function () use ($baptism, $validated): void {
            $baptism->update($this->normalizeValidatedInput($validated));
        });
        if ($baptism->service !== null) {
            ServiceUpdated::dispatch($baptism->service, $baptism->service->participants);
            $this->redirectUrl = route('service.edit', ['service' => $this->getServiceSlug($baptism->service), 'tab' => 'rites']);
        } else {
            $this->redirectUrl = route('home');
        }

        UpdatedBaptism::dispatch($user, $baptism);
        $this->messages = ['success' => 'Die Änderungen wurden gespeichert.'];

        return $baptism;
    }

    /**
     * Ermittelt den URL-Schlüssel des Gottesdienstes für die Zielroute.
     *
     * Fehlt ein vorhandener Schlüssel, wird er am Gottesdienst erzeugt und
     * damit dauerhaft gespeichert.
     *
     * @param  Service  $service  Gottesdienst, dessen Schlüssel benötigt wird.
     * @return string URL-Schlüssel des Gottesdienstes.
     */
    protected function getServiceSlug(Service $service): string
    {
        return $service->slug ?: $service->createSlug();
    }
}
