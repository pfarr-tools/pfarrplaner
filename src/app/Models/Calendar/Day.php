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

namespace App\Models\Calendar;

use App\Database\Scopes\OrderScope;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\LiturgyService;
use Carbon\Carbon;
use Database\Factories\Calendar\DayFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Class Day
 */
class Day extends Model
{
    /** @use HasFactory<DayFactory> */
    use HasFactory;

    public const DAY_TYPE_DEFAULT = 0;

    public const DAY_TYPE_LIMITED = 1;

    /**
     * @var list<string>
     */
    protected $fillable = ['date', 'name', 'description', 'day_type'];

    /**
     * @var array<string, string>
     */
    protected $casts = ['date' => 'datetime'];

    /**
     * @var list<string>
     */
    protected $appends = ['liturgy'];

    // ACCESSORS

    /**
     * Add liturgy attribute
     *
     * @return array<string, mixed> Liturgy information for the day.
     */
    public function getLiturgyAttribute(): array
    {
        /** @var array<string, mixed> $liturgy */
        $liturgy = LiturgyService::getLiturgyInfoByDate($this->date);

        return is_array($liturgy) ? $liturgy : [];
    }
    // END ACCESSORS

    // MUTATORS
    /**
     * Accept a d.m.Y-formatted string as date attribute
     *
     * @param  Carbon|string  $date  Date to set.
     */
    public function setDateAttribute($date): void
    {
        if ($date instanceof Carbon) {
            $this->attributes['date'] = $date;
        } else {
            $this->attributes['date'] = Carbon::createFromFormat('d.m.Y', $date);
        }
    }
    // END MUTATORS

    // SCOPES
    /**
     * @param  Builder<static>  $query  Query being filtered.
     * @return Builder<static>
     */
    public function scopeInMonth(Builder $query, Carbon $date)
    {
        $date->setTime(0, 0, 0)->setDay(1);

        return $query->where('date', '>=', $date)
            ->where('date', '<=', $date->copy()->addMonth()->subSecond());
    }

    /**
     * Restrict days to those visible for the given cities.
     *
     * @param  Builder<static>  $query  Query being filtered.
     * @param  Collection<array-key, mixed>  $cities  Cities to filter for.
     * @return Builder<static>
     */
    public function scopeVisibleForCities(Builder $query, $cities)
    {
        $firstCity = $cities->first();
        if (count($cities) > 0 && is_object($firstCity) && isset($firstCity->id)) {
            $cities = $cities->pluck('id');
        }

        return $query->where(
            function (Builder $q) use ($cities) {
                $q->where('day_type', self::DAY_TYPE_DEFAULT)
                    ->orWhereHas(
                        'cities',
                        function (Builder $q2) use ($cities) {
                            $q2->whereIn('city_id', $cities);
                        }
                    );
            }
        );
    }

    /**
     * @param  Builder<static>  $query  Query being filtered.
     * @param  Carbon|string  $date  Lower date bound.
     * @return Builder<static>
     */
    public function scopeStartingFrom(Builder $query, $date)
    {
        return $query->where('date', '>=', $date);
    }

    /**
     * @param  Builder<static>  $query  Query being filtered.
     * @param  Carbon|string  $date  Upper date bound.
     * @return Builder<static>
     */
    public function scopeEndingAt(Builder $query, $date)
    {
        return $query->where('date', '<=', $date);
    }
    // END SCOPES

    // SETTERS
    // SETTERS
    /**
     * @param  string  $date  Date (Y-m-d)
     * @return bool|Day False if not found, Day if found
     */
    public static function existsForDate($date)
    {
        $day = Day::where('date', $date)->first();
        if ($day === null) {
            return false;
        }

        return $day;
    }

    /**
     * Get the day that agendas are attached to
     *
     * This is needed because agendas are basically fake services linked to
     * the date of 1978-03-05.
     *
     * @return Day
     */
    public static function getAgendaDay()
    {
        $day = Day::where('date', '1978-03-05')->first();
        if ($day === null) {
            $day = Day::create(
                [
                    'date' => Carbon::create(1978, 3, 5, 0, 0, 0),
                    'name' => '__AgendaDay',
                    'description' => 'Hier werden alle Vorlagen angelegt.',
                ]
            );
        }

        return $day;
    }

    /**
     * @return void
     */
    protected static function boot()
    {
        parent::boot();
        static::addGlobalScope(new OrderScope('date', 'asc'));
    }

    /**
     * @return HasMany<Service, $this>
     */
    public function services()
    {
        return $this->hasMany(Service::class);
    }

    /**
     * @return BelongsToMany<City, $this>
     */
    public function cities()
    {
        return $this->belongsToMany(City::class);
    }
}
