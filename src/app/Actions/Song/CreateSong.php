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

namespace App\Actions\Song;

use App\Actions\AbstractCreateAction;
use App\Contracts\Song\CreatesSongs;
use App\Events\Models\Song\CreatedSong;
use App\Models\Liturgy\Song;
use App\Models\People\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Legt ein neues Lied an und übernimmt Verse und Liederbücher.
 *
 * Nach Autorisierung und Validierung werden die Stammdaten gespeichert, die
 * Beziehungen synchronisiert und die für die Bearbeitung nötigen Relationen
 * geladen. Danach wird ein CreatedSong-Ereignis ausgelöst.
 */
class CreateSong extends AbstractCreateAction implements CreatesSongs
{
    /**
     * Gibt die Verwaltungsübersicht der Lieder zurück.
     */
    public function redirectTo(): string
    {
        return route('admin.songs.index');
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(User $user, array $input): Song
    {
        Gate::forUser($user)->authorize('create', Song::class);

        /** @var array<string, mixed> $validated Validierte Eingabedaten. */
        $validated = Validator::make($input, Song::$validationRules)->validateWithBag('createSong');
        $song = Song::create(collect($validated)->except(['verses', 'songbooks'])->all());
        $song->syncVersesFromRequest($validated);
        $song->syncSongbooksFromRequest($validated);
        $song->load(Song::$relationsForEditor);

        CreatedSong::dispatch($user, $song);
        $this->messages = ['success' => 'Das neue Lied wurde gespeichert.'];

        return $song;
    }
}
