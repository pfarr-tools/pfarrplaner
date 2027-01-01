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

use App\Actions\AbstractUpdateAction;
use App\Architecture\ModuleRegistry;
use App\Contracts\Song\UpdatesSongs;
use App\Events\Models\Song\UpdatedSong;
use App\Models\Liturgy\Song;
use App\Models\People\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Ändert die Daten eines Lieds und synchronisiert seine Beziehungen.
 *
 * Neben den Stammdaten werden Verse und Liederbücher aktualisiert und die
 * Bearbeitungsrelationen neu geladen. Den Abschluss bildet ein
 * UpdatedSong-Ereignis.
 */
class UpdateSong extends AbstractUpdateAction implements UpdatesSongs
{
    /**
     * Aktualisiert ein Lied und synchronisiert dessen Verse und Liederbücher.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, Song $song, array $input): Song
    {
        Gate::forUser($user)->authorize('update', $song);

        /** @var array<string, mixed> $validated Validierte Eingabedaten. */
        $validated = Validator::make($input, app(ModuleRegistry::class)->validationRulesFor(Song::class))->validateWithBag('updateSong');
        $song->update(collect($validated)->except(['verses', 'songbooks'])->all());
        $song->syncVersesFromRequest($validated);
        $song->syncSongbooksFromRequest($validated);
        $song->load(app(ModuleRegistry::class)->relationsForEditor(Song::class));

        UpdatedSong::dispatch($user, $song);

        return $song;
    }
}
