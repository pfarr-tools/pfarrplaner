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

namespace App\Http\Controllers\Api;

use App\Models\People\Team;
use App\Models\People\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Handles CRUD requests for Team records.
 *
 * @extends AbstractApiCRUDController<Team>
 */
class TeamController extends AbstractApiCRUDController
{
    protected string $modelClass = Team::class;

    /**
     * Liefert die Teams in den Gemeinden des angemeldeten Benutzers.
     *
     * Die Ergebnisse werden alphabetisch nach Name sortiert und mit den für
     * die Indexansicht benötigten Beziehungen geladen. Ohne angemeldeten
     * Benutzer bricht die Abfrage mit HTTP 401 ab.
     *
     * @return Collection<int, Team> Sichtbare Teams.
     */
    protected function getModelsForIndex(): Collection
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);

        return Team::with($this->module()->relationsIndex)
            ->inCities($user->cities->pluck('id'))
            ->orderBy('name')
            ->get();
    }
}
