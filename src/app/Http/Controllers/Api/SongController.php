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

use App\Contracts\Song\CreatesSongs;
use App\Contracts\Song\UpdatesSongs;
use App\Liturgy\Music\ABCMusic;
use App\Models\Liturgy\Psalm;
use App\Models\Liturgy\Song;
use App\Models\Liturgy\SongReference;
use App\Models\People\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Handles CRUD requests for Song records.
 *
 * @extends AbstractApiCRUDController<Song>
 */
class SongController extends AbstractApiCRUDController
{
    protected string $modelClass = Song::class;

    /**
     * SongController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:sanctum,api');
    }

    /**
     * @return JsonResponse
     */
    public function index(Request $request)
    {
        /** @var Collection<int, mixed> $listed */
        $listed = SongReference::orderBy('code')->orderBy('reference')->get();
        $songsWithoutSongBook = Song::whereDoesntHave('songbooks')->orderBy('title')->get();
        foreach ($songsWithoutSongBook as $song) {
            $listed->push([
                'id' => 1000000 + $song->id, // fake an id
                'song_id' => $song->id,
                'song' => $song,
                'code' => '',
                'reference' => '',
                'songbook' => null,
            ]);
        }

        return response()->json($listed);
    }

    /**
     * @return JsonResponse
     */
    public function select()
    {
        $songs = Song::setEagerLoads([])->with('songbooks')->select(['id', 'title', 'alt_eg'])->get();
        $listed = [];
        foreach ($songs as $song) {
            if (count($song->songbooks) > 0) {
                $alt_eg = $song->alt_eg;
                if ($alt_eg === null || $alt_eg === '') {
                    foreach ($song->songbooks as $songbook) {
                        if ($songbook->code === 'EG') {
                            $alt_eg = $songbook->pivot->reference;
                        }
                    }
                }
                foreach ($song->songbooks as $songbook) {
                    $listed[] = [
                        'id' => $songbook->pivot->id,
                        'name' => ($songbook->code ?: $songbook->name).' '.$songbook->pivot->reference.' '
                            .(($alt_eg !== null && $alt_eg !== '' && ($songbook->code !== 'EG')) ? '(EG '.$alt_eg.') ' : '')
                            .$song->title,
                    ];
                }
            } else {
                $listed[] = [
                    'id' => 1000000 + $song->id,
                    'name' => $song->title,
                ];
            }
        }
        usort($listed, function (array $a, array $b): int {
            /** @var array{name: string} $a */
            /** @var array{name: string} $b */

            return $a['name'] <=> $b['name'];
        });

        return response()->json($listed);
    }

    /**
     * Retrieve data for a single song
     *
     * @param  int  $songReferenceId
     * @return JsonResponse
     */
    public function single($songReferenceId)
    {
        $songReference = SongReference::find($songReferenceId);
        if ($songReference === null) {
            $song = Song::findOrFail($songReferenceId - 1000000);
            $songReference = [
                'id' => 1000000 + $song->id, // fake an id
                'song_id' => $song->id,
                'song' => $song,
                'code' => '',
                'reference' => '',
                'songbook' => null,
            ];
        }

        return response()->json($songReference);
    }

    /**
     * @return JsonResponse
     */
    public function songbooks()
    {
        $songbooks = [];
        foreach (Song::all() as $song) {
            $songbooks[$song->songbook_abbreviation ?? ''] = [
                'title' => $song->songbook,
                'abbreviation' => $song->songbook_abbreviation,
            ];
        }
        foreach (Psalm::all() as $song) {
            $songbooks[$song->songbook_abbreviation ?? ''] = [
                'title' => $song->songbook,
                'abbreviation' => $song->songbook_abbreviation,
            ];
        }

        return response()->json($songbooks);
    }

    /**
     * @return JsonResponse
     */
    public function store(Request $request)
    {
        /** @var array<string, mixed> $data */
        $data = $this->validateRequest($request)['song'];
        /** @var User $user */
        $user = $request->user();
        /** @var CreatesSongs $creator */
        $creator = app($this->module()->contract('create'));
        $song = $creator->create($user, $data);

        return response()->json($song);
    }

    /**
     * @param  int|string|null  $modelId
     * @return JsonResponse
     */
    public function update(Request $request, $modelId)
    {
        /** @var Song $song */
        $song = $this->getSingleModel($request, $modelId);
        /** @var array<string, mixed> $data */
        $data = $this->validateRequest($request)['song'];
        /** @var User $user */
        $user = $request->user();
        /** @var UpdatesSongs $updater */
        $updater = app($this->module()->contract('update'));
        /** @var Song $song */
        $song = $updater->update($user, $song, $data);
        $song->refresh();
        $song->load($this->module()->relationsEditor);

        $id = $request->integer('ref');
        if ($id < 1000000) {
            /** @var array{id: int|string} $songbook */
            $songbook = $request->input('songbook');
            $songReference = SongReference::where('song_id', $song->id)
                ->where('songbook_id', $songbook['id'])
                ->firstOrFail();
            $listEntry = [
                'id' => $songReference->id,
                'name' => ($songReference->songbook->code ?: $songReference->songbook->name).' '.($songReference->reference ?? '').' '.$song->title,
            ];
            $id = $songReference->id;
        } else {
            $listEntry = [
                'id' => 1000000 + $song->id,
                'name' => $song->title,
            ];
        }

        return response()->json(compact('id', 'listEntry', 'song'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateRequest(Request $request)
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validate(
            [
                'song.title' => 'required|string',
                'song.refrain' => 'nullable|string',
                'song.copyrights' => 'nullable|string',
                'song.key' => 'nullable|string',
                'song.measure' => 'nullable|string',
                'song.note_length' => 'nullable|string',
                'song.notation' => 'nullable|string',
                'song.refrain_notation' => 'nullable|string',
                'song.refrain_text_notation' => 'nullable|string',
                'song.verses.*.number' => 'nullable',
                'song.verses.*.text' => 'nullable|string',
                'song.verses.*.refrain_before' => 'nullable|bool',
                'song.verses.*.refrain_after' => 'nullable|bool',
                'song.verses.*.notation' => 'nullable|string',
                'song.songbooks.*.code' => 'nullable|string',
                'song.songbooks.*.pivot.songbook_id' => 'nullable|int|exists:songbooks,id',
                'song.songbooks.*.pivot.reference' => 'nullable|string',
                'song.songbooks.*.pivot.color' => 'nullable|string',
            ]
        );

        return $validated;
    }

    /**
     * Music.
     *
     * @param  string|array<int, string>  $verses
     * @param  int|null  $lineNumber
     * @return mixed
     */
    public function music(Song $song, $verses = '', $lineNumber = null)
    {
        return response()->file(ABCMusic::renderToFile($song, $verses, ABCMusic::make($song, $verses, $lineNumber)));
    }
}
