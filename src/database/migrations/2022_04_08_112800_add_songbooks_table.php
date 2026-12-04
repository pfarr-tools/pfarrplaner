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

use App\Models\Liturgy\Item;
use App\Models\Liturgy\Song;
use App\Models\Liturgy\Songbook;
use App\Models\Liturgy\SongReference;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::dropIfExists('songbooks');
        Schema::create('songbooks', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('description')->nullable();
            $table->string('image')->nullable();
            $table->string('isbn')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('song_songbook');
        Schema::create('song_songbook', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('song_id');
            $table->unsignedBigInteger('songbook_id');
            $table->string('code')->nullable();
            $table->string('reference')->nullable();
        });

        $this->migrateSongbooks();

        $this->migrateLiturgyItems();

    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::drop('songbooks');
        Schema::drop('song_songbook');
    }

    /**
     * Überführt die an Liedern gespeicherten Gesangbuchangaben in eigenständige Gesangbücher.
     *
     * Die Lieder werden über die Pivot-Tabelle mit ihren Gesangbüchern verknüpft; doppelte Lieder werden zusammengeführt und anschließend gelöscht.
     */
    protected function migrateSongbooks(): void
    {
        $songbooks = [];
        foreach (Song::all() as $song) {
            $abbreviation = $song->songbook_abbreviation ?? '';
            if ($abbreviation !== '') {
                $songbooks[$abbreviation] = $song->songbook;
            }
        }
        foreach ($songbooks as $code => $songbook) {
            Songbook::create([
                'name' => $songbook,
                'code' => $code,
            ]);
        }

        // attach songs
        $delete = collect();
        foreach (Songbook::all() as $songbook) {
            $count = Song::where('songbook_abbreviation', $songbook->code)->count();
            echo 'Migrating '.$count.' songs from '.$songbook->name.' ('.($songbook->code ?? '').")...\n";
            // attach to songs
            foreach (Song::where('songbook_abbreviation', $songbook->code)->get() as $song) {
                $song->songbooks()->sync([]);
                $song->songbooks()->attach([$songbook->id => ['reference' => $song->reference, 'code' => $song->songbook_abbreviation]]);

                // find duplicates for this song
                $duplicates = Song::where('title', $song->title)
                    ->where('id', '!=', $song->id)
                    ->where('songbook_abbreviation', '!=', $song->songbook_abbreviation)->get();
                foreach ($duplicates as $duplicate) {
                    echo 'Found duplicate for Song #'.$song->id.' ('
                        .($song->songbook_abbreviation ?? '').' '.($song->reference ?? '').' '.$song->title
                        .'): #'.$duplicate->id.' ('.($duplicate->songbook_abbreviation ?? '').' '.($duplicate->reference ?? '').")\n";
                    if (($duplicate->songbook_abbreviation ?? '') !== '') {
                        $sb2 = Songbook::where('code', $duplicate->songbook_abbreviation)->first();
                        if ($sb2 !== null) {
                            echo 'Attaching songbook '.$sb2->id.' ('.($sb2->code ?? '').'), '.($duplicate->reference ?? '').' to song #'.$song->id."\n";
                            if (! $song->songbooks->pluck('code')->contains($sb2->code)) {
                                $song->songbooks()->attach([$sb2->id => ['reference' => $duplicate->reference, 'code' => $duplicate->songbook_abbreviation]]);
                                $song->refresh();
                            } else {
                                echo 'Song already has '.($sb2->code ?? '')." reference\n";
                            }
                        } else {
                            echo 'No songbook with with code '.($duplicate->songbook_abbreviation ?? '')." found\n";
                        }
                    }
                    $delete->push($duplicate->id);
                }
            }
        }

        Song::whereIn('id', $delete)->delete();
    }

    /**
     * Ersetzt in Liturgieelementen vom Typ „song“ die serialisierte Liedangabe durch den zugehörigen Gesangbuchverweis.
     *
     * Elemente ohne passenden Verweis bleiben unverändert; fehlende Verweise werden ausgegeben.
     */
    protected function migrateLiturgyItems(): void
    {
        /** @var Item $item */
        foreach (Item::where('data_type', 'song')->get() as $item) {
            /** @var array<string, mixed> $data */
            $data = $item->data;
            if (isset($data['song'])) {
                /** @var array{songbook_abbreviation: string, reference: string} $song */
                $song = $data['song'];
                $reference = SongReference::where('code', $song['songbook_abbreviation'])
                    ->where('reference', $song['reference'])->first();
                if ($reference !== null) {
                    $data['song'] = json_decode((string) json_encode($reference), true);
                    $item->forceFill(['serialized_data' => serialize($data)])->save();
                } else {
                    if (trim($song['songbook_abbreviation'].$song['reference']) !== '') {
                        echo "No reference found for LiturgyItem #{$item->id}: {$song['songbook_abbreviation']} {$song['reference']}\n";
                    }
                }
            }
        }
    }
};
