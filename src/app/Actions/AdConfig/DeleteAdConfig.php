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

namespace App\Actions\AdConfig;

use App\Actions\AbstractDeleteAction;
use App\Contracts\AdConfig\DeletesAdConfigs;
use App\Events\Models\AdConfig\DeletedAdConfig;
use App\Models\Ads\AdConfig;
use App\Models\People\User;
use Illuminate\Support\Facades\Gate;

/**
 * Entfernt eine Anzeigenkonfiguration aus der Datenbank.
 *
 * Die Löschberechtigung wird geprüft; anschließend wird die Konfiguration
 * gelöscht, ein DeletedAdConfig-Ereignis ausgelöst und eine Erfolgsmeldung
 * hinterlegt.
 */
class DeleteAdConfig extends AbstractDeleteAction implements DeletesAdConfigs
{
    /**
     * Gibt keine eigene Zielroute zurück.
     *
     * Die Weiterleitung erfolgt im aufrufenden Gottesdienst-Kontext, da die
     * Anzeigenkonfiguration dort verwaltet wird.
     */
    public function redirectTo(): string
    {
        return '';
    }

    /**
     * Löscht die übergebene Anzeigenkonfiguration nach der Autorisierung.
     *
     * @param  User  $user  Benutzer, dessen Berechtigung geprüft wird.
     * @param  AdConfig  $adConfig  Zu löschende Anzeigenkonfiguration.
     * @return bool|null Ergebnis des Datenbanklöschvorgangs.
     */
    public function delete(User $user, AdConfig $adConfig): ?bool
    {
        Gate::forUser($user)->authorize('delete', $adConfig);
        $result = $adConfig->delete();
        DeletedAdConfig::dispatch($user, $adConfig);
        $this->messages = ['success' => 'Die Anzeigenkonfiguration wurde gelöscht.'];

        return $result;
    }
}
