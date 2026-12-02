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

namespace App\Actions\Psalm;

use App\Actions\AbstractUpdateAction;
use App\Contracts\Psalm\UpdatesPsalms;
use App\Events\Models\Psalm\UpdatedPsalm;
use App\Models\Liturgy\Psalm;
use App\Models\People\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Ändert die Angaben eines Psalms.
 *
 * Die Änderungsberechtigung wird geprüft, die Eingaben validiert und der
 * Psalm gespeichert. Anschließend wird ein UpdatedPsalm-Ereignis ausgelöst.
 */
class UpdatePsalm extends AbstractUpdateAction implements UpdatesPsalms
{
    /**
     * Gibt die Übersicht der Psalmen zurück.
     */
    public function redirectTo(): string
    {
        return route('admin.psalms.index');
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, Psalm $psalm, array $input): Psalm
    {
        Gate::forUser($user)->authorize('update', $psalm);
        /** @var array<string, mixed> $input Validierte Eingabedaten. */
        $input = Validator::make($input, Psalm::$validationRules)->validateWithBag('updatePsalm');
        $psalm->update($input);
        UpdatedPsalm::dispatch($user, $psalm);
        $this->messages = ['success' => 'Der Psalm wurde gespeichert.'];

        return $psalm;
    }
}
