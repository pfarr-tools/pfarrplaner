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

use App\Actions\AbstractDeleteAction;
use App\Contracts\ServiceGroup\DeletesServiceGroups;
use App\Events\Models\ServiceGroup\DeletedServiceGroup;
use App\Models\People\User;
use App\Models\ServiceGroup;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht eine Dienstgruppe und ihre Zuordnungen zu Gottesdiensten.
 *
 * Vor dem Löschen der Gruppe werden alle Verknüpfungen zu Gottesdiensten
 * entfernt. Danach wird ein DeletedServiceGroup-Ereignis ausgelöst.
 */
class DeleteServiceGroup extends AbstractDeleteAction implements DeletesServiceGroups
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
     * Trennt die Gottesdienste und löscht die Dienstgruppe.
     *
     * @param  User  $user  Benutzer, dessen Löschberechtigung geprüft wird.
     * @param  ServiceGroup  $serviceGroup  Zu löschende Dienstgruppe.
     * @return bool|null Ergebnis des Datenbanklöschvorgangs.
     */
    public function delete(User $user, ServiceGroup $serviceGroup): ?bool
    {
        Gate::forUser($user)->authorize('delete', $serviceGroup);
        $serviceGroup->services()->detach();
        $result = $serviceGroup->delete();
        DeletedServiceGroup::dispatch($user, $serviceGroup);
        $this->messages = ['success' => 'Die Dienstgruppe wurde gelöscht.'];

        return $result;
    }
}
