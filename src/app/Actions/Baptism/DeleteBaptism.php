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

use App\Actions\AbstractDeleteAction;
use App\Contracts\Baptism\DeletesBaptisms;
use App\Events\Models\Baptism\DeletedBaptism;
use App\Models\People\User;
use App\Models\Rites\Baptism;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht eine Taufe nach Autorisierung.
 *
 * Die Löschberechtigung wird geprüft und ein DeletedBaptism-Ereignis ausgelöst.
 */
class DeleteBaptism extends AbstractDeleteAction implements DeletesBaptisms
{
    /**
     * Löscht eine Taufe nach Autorisierung.
     *      *
     *      * @param  User  $user  Benutzer mit Löschberechtigung.
     *      * @param  Baptism  $baptism  Zu löschende Taufe.
     *      * @return bool|null Ergebnis des Löschvorgangs.
     */
    public function delete(User $user, Baptism $baptism): ?bool
    {
        Gate::forUser($user)->authorize('delete', $baptism);

        $result = $this->transaction(static fn (): ?bool => $baptism->delete());

        DeletedBaptism::dispatch($user, $baptism);

        return $result;
    }
}
