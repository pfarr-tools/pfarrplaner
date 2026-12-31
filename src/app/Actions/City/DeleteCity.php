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

use App\Actions\AbstractDeleteAction;
use App\Contracts\City\DeletesCities;
use App\Events\Models\City\DeletedCity;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht eine Kirchengemeinde nach erfolgreicher Autorisierung.
 *
 * Vor dem Entfernen wird ein DeletedCity-Ereignis ausgelöst und eine
 * Erfolgsmeldung für die Anzeige hinterlegt.
 */
class DeleteCity extends AbstractDeleteAction implements DeletesCities
{
    /**
     * Gibt die Übersicht der Kirchengemeinden zurück.
     */
    public function redirectTo(): string
    {
        return City::getSingleRoute('web', 'index');
    }

    /**
     * @throws AuthorizationException
     */
    public function delete(User $user, City $city): bool
    {
        Gate::forUser($user)->authorize('delete', $city);
        $result = $this->transaction(static fn (): ?bool => $city->delete());
        DeletedCity::dispatch($user, $city);
        $this->messages = ['success' => 'Die Kirchengemeinde wurde gelöscht.'];

        return (bool) $result;

    }
}
