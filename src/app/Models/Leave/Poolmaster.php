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

namespace App\Models\Leave;

use App\Models\AbstractModel;
use App\Models\People\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Verwaltet die zeitlich begrenzte Verantwortlichkeit für einen Vertretungspool.
 *
 * Der Datensatz verknüpft eine Person mit einem Pool und einem Gültigkeits-
 * zeitraum und gehört zur Fachdomäne der Abwesenheitsverwaltung.
 *
 * @property int $id
 * @property int $pool_id
 * @property int $user_id
 * @property Carbon $start
 * @property Carbon $end
 * @property-read Pool|null $pool
 */
class Poolmaster extends AbstractModel
{
    protected $fillable = ['id',  'pool_id', 'user_id', 'start', 'end'];

    protected $casts = ['start' => 'date', 'end' => 'date'];

    protected static string $prefix = 'poolmaster';

    protected static string $prefixPlural = 'poolmaster';

    public static array $exceptRoutes = ['web' => ['show'], 'api' => ['show']];

    public static array $validationRules = [
        'pool_id' => 'required|integer|exists:pools,id',
        'user_id' => 'required|integer|exists:users,id',
        'start' => 'required|date',
        'end' => 'required|date',
    ];

    /**
     * @return BelongsTo<Pool, $this>
     */
    public function pool()
    {
        return $this->belongsTo(Pool::class, 'pool_id', 'id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    /**
     * @return HasMany<Replacement, $this>
     */
    public function currentReplacements(): HasMany
    {
        return $this->hasMany(Replacement::class, 'pool_id', 'pool_id')
            ->with('absence')
            ->where('from', '<=', Carbon::now())
            ->where('to', '>=', Carbon::now());
    }

    /**
     * @return array<string, mixed>|false
     */
    public static function getAdminModuleConfig()
    {
        return false;
    }

    /**
     * Liefert die Anzeigebezeichnung der Poolverantwortlichkeit.
     *
     * @return string Poolname und Gültigkeitszeitraum.
     */
    public function getLabelAttribute(): string
    {
        return ($this->pool !== null ? $this->pool->name.', ' : '').$this->start.'-'.$this->end;
    }

    /**
     * Get an empty model instance
     *
     * @override AbstractModel::getEmptyModel() because Poolmaster has no name field
     */
    public static function getEmptyModel(): AbstractModel
    {
        $model = new self;
        $data = array_merge(array_fill_keys($model->getFillable(), null), $model->fillDefaults());
        $model->fill($data);

        return $model;
    }

    /**
     * Mutator for start date, needed to deal with ISO date strings
     *
     * @param  mixed  $value  Date value.
     */
    public function setStartAttribute($value): void
    {
        $this->attributes['start'] = (bool) $value && (is_string($value) || is_int($value) || is_float($value) || $value instanceof \DateTimeInterface)
            ? Carbon::parse($value)->toDateString()
            : null;
    }

    /**
     * Mutator for end date, needed to deal with ISO date strings
     *
     * @param  mixed  $value  Date value.
     */
    public function setEndAttribute($value): void
    {
        $this->attributes['end'] = (bool) $value && (is_string($value) || is_int($value) || is_float($value) || $value instanceof \DateTimeInterface)
            ? Carbon::parse($value)->toDateString()
            : null;
    }
}
