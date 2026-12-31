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

use App\Actions\AbstractCreateAction;
use App\Contracts\Baptism\CreatesBaptisms;
use App\Events\Models\Baptism\CreatedBaptism;
use App\Models\People\User;
use App\Models\Rites\Baptism;
use App\Models\Service;
use Illuminate\Support\Facades\Gate;

/**
 * Legt eine neue Taufe mit sinnvollen Ausgangswerten an.
 *
 * Die Aktion bestimmt den zugehörigen Gottesdienst, prüft die
 * Anlege-Berechtigung und löst nach dem Speichern ein CreatedBaptism-Ereignis
 * aus. Die eigentlichen Eingaben werden beim Anlegen noch nicht übernommen.
 */
class CreateBaptism extends AbstractCreateAction implements CreatesBaptisms
{
    use NormalizesBaptismData;

    /**
     * Gibt keine eigene Zielroute zurück.
     *
     * Nach dem Anlegen einer Taufe wird die Übersicht des Starts verwendet.
     */
    public function redirectTo(): string
    {
        return '';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(User $user, array $input): Baptism
    {
        Gate::forUser($user)->authorize('create', Baptism::class);

        /** @var int|string|null $serviceId Kennung des zugehörigen Gottesdienstes. */
        $serviceId = $input['service_id'] ?? $input['service'] ?? null;
        $service = (bool) $serviceId ? Service::find((int) $serviceId) : null;
        $baptism = $this->transaction(fn (): Baptism => Baptism::create($this->draftDefaults($user, $service)));

        CreatedBaptism::dispatch($user, $baptism);
        $this->messages = ['success' => 'Die neue Taufe wurde angelegt.'];

        return $baptism;
    }
}
