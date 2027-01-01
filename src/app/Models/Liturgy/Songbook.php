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
use App\Traits\HasNameLabel;
use Database\Factories\Liturgy\SongbookFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A songbook that groups songs for liturgical use.
 *
 * @property-read Pivot&object{songbook_id: int, reference: string, code: string, color: string} $pivot Pivot data of a song-songbook relation.
 */
class Songbook extends Model
{
    use HasAttributeLabels;

    /** @use HasFactory<SongbookFactory> */
    use HasFactory;

    use HasNameLabel;

    protected $appends = ['label'];

    protected $fillable = ['name', 'code', 'description', 'isbn', 'image'];

    /**
     * @return BelongsToMany<Song, $this, Pivot>
     */
    public function songs(): BelongsToMany
    {
        return $this->belongsToMany(Song::class)->withPivot(['id', 'reference']);
    }

    /**
     * @return string
     */
    public function getImageField()
    {
        return 'image';
    }
}
