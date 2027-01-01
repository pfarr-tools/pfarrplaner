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

namespace App\Models\Liturgy;

use App\Traits\HasAttributeLabels;
use Database\Factories\Liturgy\SongFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Verwaltet ein Lied mit Text, Noten und Gesangbuchzuordnungen.
 *
 * Das Modell ist die Grundlage der Liedverwaltung in der Liturgie und hält
 * Verse, Refrainangaben und die zugehörigen Gesangbücher.
 */
class Song extends Model
{
    use HasAttributeLabels;

    /** @use HasFactory<SongFactory> */
    use HasFactory;

    protected $appends = ['label'];

    protected $fillable = [
        'title',
        'refrain',
        'copyrights',
        'songbook',
        'songbook_abbreviation',
        'reference',
        'key',
        'measure',
        'note_length',
        'prolog',
        'notation',
        'refrain_notation',
        'refrain_text_notation',
        'alt_eg',
    ];

    protected $with = ['verses', 'songbooks'];

    /**
     * Liefert den Titel des Liedes als Anzeigebezeichnung.
     *
     * @return string Titel oder leere Zeichenkette.
     */
    public function getLabelAttribute(): string
    {
        return $this->title ?: '';
    }

    /**
     * @return HasMany<SongVerse, $this>
     */
    public function verses(): HasMany
    {
        return $this->hasMany(SongVerse::class);
    }

    /**
     * @return BelongsToMany<Songbook, $this, Pivot>
     */
    public function songbooks(): BelongsToMany
    {
        return $this->belongsToMany(Songbook::class)->withPivot(['id', 'reference', 'code', 'color']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function syncVersesFromRequest(array $data): void
    {
        $this->verses()->delete();
        /** @var array<int, array<string, mixed>> $verses */
        $verses = $data['verses'] ?? [];
        foreach ($verses as $verse) {
            $verse['song_id'] = $this->id;
            SongVerse::create($verse);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function syncSongbooksFromRequest(array $data): void
    {
        if (! isset($data['songbooks'])) {
            return;
        }

        $sync = [];
        /** @var array<int, array{code?: mixed, pivot?: array{songbook_id?: int|string|null, reference?: mixed, color?: mixed}}> $songbooks */
        $songbooks = $data['songbooks'];
        foreach ($songbooks as $item) {
            $songbookId = $item['pivot']['songbook_id'] ?? null;
            if ($songbookId === null || $songbookId === 0 || $songbookId === '') {
                continue;
            }

            $sync[$songbookId] = [
                'reference' => $item['pivot']['reference'] ?? '',
                'code' => $item['code'] ?? '',
                'color' => $item['pivot']['color'] ?? '',
            ];
        }

        $this->songbooks()->sync($sync, true);
    }
}
