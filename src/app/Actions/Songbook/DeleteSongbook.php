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

namespace App\Actions\Songbook;

use App\Actions\AbstractDeleteAction;
use App\Contracts\Songbook\DeletesSongbooks;
use App\Events\Models\Songbook\DeletedSongbook;
use App\Models\Liturgy\Songbook;
use App\Models\People\User;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht ein Liederbuch nach erfolgreicher Autorisierung.
 *
 * Das Entfernen aus der Datenbank wird von einem DeletedSongbook-Ereignis
 * begleitet und über eine Erfolgsmeldung für die Anzeige quittiert.
 */
class DeleteSongbook extends AbstractDeleteAction implements DeletesSongbooks
{
    /**
     * Gibt die Verwaltungsübersicht der Liederbücher zurück.
     */
    public function redirectTo(): string
    {
        return route('admin.songbooks.index');
    }

    /**
     * Löscht das übergebene Liederbuch.
     *
     * @param  User  $user  Benutzer, dessen Löschberechtigung geprüft wird.
     * @param  Songbook  $songbook  Zu löschendes Liederbuch.
     * @return bool|null Ergebnis des Datenbanklöschvorgangs.
     */
    public function delete(User $user, Songbook $songbook): ?bool
    {
        Gate::forUser($user)->authorize('delete', $songbook);
        $result = $songbook->delete();
        DeletedSongbook::dispatch($user, $songbook);
        $this->messages = ['success' => 'Das Liederbuch wurde gelöscht.'];

        return $result;
    }
}
