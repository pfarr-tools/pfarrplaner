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

namespace App\Actions\StreetRange;

use App\Actions\AbstractUpdateAction;
use App\Contracts\StreetRange\UpdatesStreetRanges;
use App\Events\Models\StreetRange\UpdatedStreetRange;
use App\Models\People\User;
use App\Models\Places\StreetRange;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Ändert die Angaben eines Straßenbereichs.
 *
 * Die Pfarramtskennung bleibt unverändert, die übrigen Eingaben werden
 * validiert und gespeichert. Den Abschluss bildet ein
 * UpdatedStreetRange-Ereignis.
 */
class UpdateStreetRange extends AbstractUpdateAction implements UpdatesStreetRanges
{
    /**
     * Gibt keine eigene Zielroute zurück.
     *
     * Straßenbereiche werden im Kontext des zugehörigen Pfarramts bearbeitet.
     */
    public function redirectTo(): string
    {
        return '';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, StreetRange $streetRange, array $input): StreetRange
    {
        Gate::forUser($user)->authorize('update', $streetRange);
        $input['parish_id'] = $streetRange->parish_id;
        /** @var array<string, mixed> $input */
        $input = Validator::make($input, StreetRange::$validationRules)->validateWithBag('updateStreetRange');
        $streetRange->update($input);
        UpdatedStreetRange::dispatch($user, $streetRange);
        $this->messages = ['success' => 'Der Straßenbereich wurde geändert.'];

        return $streetRange;
    }
}
