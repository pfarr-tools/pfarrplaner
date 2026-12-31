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

use App\Actions\AbstractUpdateAction;
use App\Contracts\Replacement\UpdatesReplacements;
use App\Events\Models\Replacement\UpdatedReplacement;
use App\Models\Leave\Replacement;
use App\Models\People\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Ändert die Angaben einer Vertretung und ihrer zugeordneten Personen.
 *
 * Die Abwesenheitskennung bleibt unverändert, die Benutzerkennungen werden
 * normalisiert. Sind Personen übermittelt, wird die Zuordnung synchronisiert;
 * danach wird ein UpdatedReplacement-Ereignis ausgelöst.
 */
class UpdateReplacement extends AbstractUpdateAction implements UpdatesReplacements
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
    public function update(User $user, Replacement $replacement, array $input): Replacement
    {
        Gate::forUser($user)->authorize('update', $replacement);
        $users = $input['users'] ?? [];
        if (! is_array($users)) {
            $users = [];
        }
        foreach ($users as $id => $userData) {
            $users[$id] = is_array($userData) ? ($userData['id'] ?? $userData) : $userData;
        }

        $input['absence_id'] = $replacement->absence_id;
        unset($input['users']);
        /** @var array<string, mixed> $input */
        $input = Validator::make($input, Replacement::$validationRules)->validateWithBag('updateReplacement');
        $replacement = $this->transaction(function () use ($replacement, $input, $users): Replacement {
            $replacement->update($input);
            if ($users !== []) {
                $replacement->users()->sync($users);
            }

            return $replacement;
        });
        UpdatedReplacement::dispatch($user, $replacement);
        $this->messages = ['success' => 'Die Vertretung wurde geändert.'];

        return $replacement;
    }
}
