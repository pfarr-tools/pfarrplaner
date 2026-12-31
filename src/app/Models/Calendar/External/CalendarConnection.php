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

namespace App\Models\Calendar\External;

use App\Models\Calendar\CalendarDefinition;
use App\Models\People\User;
use App\Models\Places\City;
use Database\Factories\Calendar\External\CalendarConnectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/** External calendar connection for a user. */
class CalendarConnection extends Model
{
    /** @use HasFactory<CalendarConnectionFactory> */
    use HasFactory;

    public const CONNECTION_TYPE_OWN = 1;

    public const CONNECTION_TYPE_ALL = 2;

    protected $fillable = [
        'user_id',
        'calendar_definition_id',
        'title',
        'include_hidden',
        'include_alternate',
        'include_vacations',
        'include_rite_anniversaries',
    ];

    protected $with = ['user', 'definition', 'cities'];

    protected $appends = ['uri'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<CalendarDefinition, $this>
     */
    public function definition(): BelongsTo
    {
        return $this->belongsTo(CalendarDefinition::class, 'calendar_definition_id');
    }

    /**
     * Liest einen Filterwert aus der zugrunde liegenden Definition oder dem Legacy-Feld.
     */
    public function filterFlag(string $key): bool
    {
        $filters = $this->definition?->filters;
        if (is_array($filters) && array_key_exists($key, $filters)) {
            return (bool) $filters[$key];
        }

        return (bool) ($this->getAttribute($key) ?? false);
    }

    /**
     * Liefert die wirksame Verbindungsart einer Gemeinde.
     */
    public function connectionTypeForCity(City $city): int
    {
        if ($this->definition instanceof CalendarDefinition) {
            return $this->definition->connectionTypeForCity($city->id);
        }
        $pivotType = $city->pivot?->getAttribute('connection_type');

        return is_numeric($pivotType) ? (int) $pivotType : 0;
    }

    /**
     * @return BelongsToMany<City, $this>
     */
    public function cities()
    {
        return $this->belongsToMany(City::class)->withPivot('connection_type');
    }

    /**
     * Gibt die CalDAV-URI dieser Verbindung zurück.
     *
     * @return string CalDAV-URI der Verbindung.
     */
    public function getUriAttribute(): string
    {
        $user = $this->user ?? throw new \LogicException('Calendar connection has no owner.');
        $slug = $this->definition instanceof CalendarDefinition
            ? $this->definition->slug
            : Str::slug($this->title);

        return url('/dav/calendars/'.($user->email ?? '').'/'.$slug).'/';
    }
}
