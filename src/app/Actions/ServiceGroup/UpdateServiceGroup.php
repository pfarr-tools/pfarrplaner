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

namespace App\Actions\ServiceGroup;

use App\Actions\AbstractUpdateAction;
use App\Contracts\ServiceGroup\UpdatesServiceGroups;
use App\Events\Models\ServiceGroup\UpdatedServiceGroup;
use App\Models\People\User;
use App\Models\ServiceGroup;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Ändert die Angaben einer Dienstgruppe.
 *
 * Die Änderungsberechtigung wird geprüft, die Eingaben validiert und die
 * Gruppe gespeichert. Anschließend wird ein UpdatedServiceGroup-Ereignis
 * ausgelöst.
 */
class UpdateServiceGroup extends AbstractUpdateAction implements UpdatesServiceGroups
{
    /**
     * Gibt keine eigene Zielroute zurück.
     *
     * Die Weiterleitung erfolgt über die Übersicht, aus der die Aktion
     * aufgerufen wurde.
     */
    public function redirectTo(): string
    {
        return '';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, ServiceGroup $serviceGroup, array $input): ServiceGroup
    {
        Gate::forUser($user)->authorize('update', $serviceGroup);
        /** @var array<string, mixed> $input */
        $input = Validator::make($input, ServiceGroup::$validationRules)->validateWithBag('updateServiceGroup');
        $serviceGroup->update($input);
        UpdatedServiceGroup::dispatch($user, $serviceGroup);
        $this->messages = ['success' => 'Die Dienstgruppe wurde geändert.'];

        return $serviceGroup;
    }
}
