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

namespace App\Models\People;

use App\Models\Places\City;
use App\Services\NameService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Class ListedUser
 * This class helps to retrieve records from the users table without all the role, etc. ... overload
 */
class ListedPerson extends Model
{
    protected $table = 'users';

    protected $appends = ['name'];

    /**
     * Liefert den formatierten Namen einer in einer Liste geführten Person.
     *
     * Vorname und Nachname werden über den Namensdienst in der Reihenfolge
     * Vorname Nachname zusammengestellt.
     *
     * @return string Anzeigename der Person.
     */
    public function getNameAttribute(): string
    {
        return (new NameService($this->first_name ?? '', $this->last_name ?? '', $this->title ?? ''))
            ->format(NameService::FIRST_LAST);
    }

    /**
     * @return BelongsToMany<City, $this, Pivot>
     */
    public function cityScopes()
    {
        return $this->belongsToMany(City::class, 'user_scopes', 'user_id');
    }

    /**
     * @param  Builder<static>  $query  Query being filtered.
     * @return Builder<static>
     */
    public function scopeVisibleFor(Builder $query, User $user)
    {
        return $query->whereHas('cityScopes', function (Builder $q) use ($user) {
            return $q->whereIn('city_id', $user->cities->pluck('id'));
        });
    }
}
