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

use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Verwaltet einen liturgischen Baustein innerhalb eines Gottesdienstes.
 *
 * Ein Block fasst mehrere Elemente wie Lieder oder Texte zusammen und wird
 * über die Sortierspalte in der vorgegebenen Reihenfolge ausgegeben.
 */
class Block extends Model
{
    /** @var list<string> */
    protected $with = ['items'];

    protected $table = 'liturgy_blocks';

    protected $fillable = ['title', 'instructions', 'service_id', 'sortable'];

    /**
     * @return void
     */
    protected static function boot()
    {
        parent::boot();

        // Order by sortable ASC
        static::addGlobalScope('order', function (Builder $builder) {
            $builder->orderBy('sortable', 'asc');
        });
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * Return the ordered-content records assigned to this liturgy block.
     *
     * @return HasMany<Item, $this>
     */
    public function items()
    {
        return $this->hasMany(Item::class, 'liturgy_block_id');
    }
}
