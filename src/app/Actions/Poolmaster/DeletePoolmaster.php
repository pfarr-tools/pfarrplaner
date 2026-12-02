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

namespace App\Actions\Poolmaster;

use App\Actions\AbstractDeleteAction;
use App\Contracts\Poolmaster\DeletesPoolmasters;
use App\Events\Models\Poolmaster\DeletedPoolmaster;
use App\Models\Leave\Poolmaster;
use App\Models\People\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht einen Einsatz als Poolmaster:in.
 *
 * Die Löschberechtigung wird geprüft, die Zielroute auf den Monat des
 * Einsatzbeginns gesetzt und ein DeletedPoolmaster-Ereignis ausgelöst.
 */
class DeletePoolmaster extends AbstractDeleteAction implements DeletesPoolmasters
{
    /** @var array<string, mixed>|null */
    protected $forward = null;

    /**
     * Gibt die Abwesenheitsübersicht für den gemerkten Monat zurück.
     *
     * Ohne gemerkte Parameter wird die aktuelle Übersicht verwendet.
     */
    public function redirectTo(): string
    {
        return route('absences.index', $this->forward);
    }

    /**
     * @throws AuthorizationException
     */
    public function delete(User $user, Poolmaster $poolmaster): bool
    {
        Gate::forUser($user)->authorize('delete', $poolmaster);
        $this->forward = ['year' => Carbon::parse($poolmaster->start)->year, 'month' => Carbon::parse($poolmaster->start)->month];
        DeletedPoolmaster::dispatch($user, $poolmaster);
        $this->messages = ['success' => 'Der Einsatz als Poolmaster:in wurde gelöscht.'];

        return (bool) $poolmaster->delete();

    }
}
