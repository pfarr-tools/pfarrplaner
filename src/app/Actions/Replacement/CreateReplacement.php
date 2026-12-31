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

namespace App\Actions\Replacement;

use App\Actions\AbstractCreateAction;
use App\Contracts\Replacement\CreatesReplacements;
use App\Events\Models\Replacement\CreatedReplacement;
use App\Models\Leave\Absence;
use App\Models\Leave\Replacement;
use App\Models\People\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Legt eine Vertretung für eine Abwesenheit an.
 *
 * Die Anlege-Berechtigung wird gegen die Abwesenheit geprüft, die
 * Benutzerkennungen aus den Eingaben normalisiert und die Vertretung mit den
 * zugeordneten Personen gespeichert. Danach wird ein
 * CreatedReplacement-Ereignis ausgelöst.
 */
class CreateReplacement extends AbstractCreateAction implements CreatesReplacements
{
    /**
     * Gibt keine eigene Zielroute zurück.
     *
     * Vertretungen werden im Kontext der zugehörigen Abwesenheit bearbeitet.
     */
    public function redirectTo(): string
    {
        return '';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(User $user, Absence $absence, array $input): Replacement
    {
        Gate::forUser($user)->authorize('create', [Replacement::class, $absence]);
        $users = $input['users'] ?? [];
        if (! is_array($users)) {
            $users = [];
        }
        foreach ($users as $id => $userData) {
            $users[$id] = is_array($userData) ? ($userData['id'] ?? $userData) : $userData;
        }

        $input['absence_id'] = $absence->id;
        unset($input['users']);
        /** @var array<string, mixed> $input */
        $input = Validator::make($input, Replacement::$validationRules)->validateWithBag('createReplacement');
        $replacement = $this->transaction(function () use ($input, $users): Replacement {
            $replacement = Replacement::create($input);
            $replacement->users()->sync($users);

            return $replacement;
        });
        CreatedReplacement::dispatch($user, $replacement);
        $this->messages = ['success' => 'Die Vertretung wurde gespeichert.'];

        return $replacement;
    }
}
