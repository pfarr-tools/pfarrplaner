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

use App\Actions\AbstractDeleteAction;
use App\Contracts\Parish\DeletesParishes;
use App\Events\Models\Parish\DeletedParish;
use App\Models\Parish;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht ein Pfarramt einer Kirchengemeinde.
 *
 * Die Löschberechtigung wird geprüft und die zugehörige Gemeinde für die
 * Zielroute ermittelt; fehlt sie, bricht die Aktion mit HTTP 404 ab. Das
 * Löschen wird von einem DeletedParish-Ereignis begleitet.
 */
class DeleteParish extends AbstractDeleteAction implements DeletesParishes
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
     * Delete a parish
     *
     * @return Parish|bool|null
     *
     * @throws AuthorizationException
     */
    public function delete(User $user, Parish $parish)
    {
        Gate::forUser($user)->authorize('delete', $parish);
        $city = $parish->owningCity;
        abort_unless($city instanceof City, 404);
        $this->city = $city;
        DeletedParish::dispatch($user, $parish);
        $this->messages = ['success' => 'Das Pfarramt wurde gelöscht.'];

        return $parish->delete();

    }
}
