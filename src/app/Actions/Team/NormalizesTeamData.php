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

namespace App\Actions\Team;

/**
 * Normalisiert die Benutzerzuordnung eines Teams.
 *
 * Das Trait wandelt übermittelte Benutzereinträge aus Arrays und Objekten in
 * Kennungen um, verwirft leere Werte und liefert eine fortlaufend nummerierte
 * Liste für die Synchronisierung der Teammitglieder.
 */
trait NormalizesTeamData
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function normalizeInput(array $input): array
    {
        /** @var array{users?: array<int, mixed>} $input */
        $input['users'] = collect($input['users'] ?? [])
            ->map(function (mixed $user) {
                if (is_array($user)) {
                    return $user['id'] ?? null;
                }

                if (is_object($user)) {
                    return $user->id ?? null;
                }

                return $user;
            })
            ->filter()
            ->values()
            ->all();

        return $input;
    }
}
