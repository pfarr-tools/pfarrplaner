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

namespace App\Models;

use App\Models\Places\City;
use App\Models\Seating\SeatingSection;
use App\Traits\HasCityScopes;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Class Location
 */
class Location extends AbstractModel
{
    use HasCityScopes;

    /** @use HasFactory<LocationFactory> */
    use HasFactory;

    protected static string $prefix = 'ort';

    protected static string $prefixPlural = 'orte';

    public static array $exceptRoutes = ['web' => ['show'], 'api' => ['show']];

    public static array $validationRules = [
        'name' => 'required|max:255',
        'city_id' => 'required|exists:cities,id',
        'default_time' => 'nullable|date_format:H:i',
        'cc_default_location' => 'nullable|string',
        'alternate_location_id' => 'nullable|int|exists:locations,id',
        'general_location_name' => 'nullable|string',
        'at_text' => 'nullable|string',
        'instructions' => 'nullable|string',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'city_id',
        'default_time',
        'cc_default_location',
        'alternate_location_id',
        'general_location_name',
        'at_text',
        'instructions',
    ];

    protected $with = ['seatingSections', 'city'];

    protected $appends = ['fullName'];

    /**
     * Return the city associated with this model.
     *
     * @return BelongsTo<City, $this>
     */
    public function city()
    {
        return $this->belongsTo(City::class);
    }

    /**
     * @return HasMany<Service, $this>
     */
    public function services()
    {
        return $this->hasMany(Service::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function alternateLocation()
    {
        return $this->belongsTo(Location::class, 'alternate_location_id');
    }

    /**
     * @return HasMany<SeatingSection, $this>
     */
    public function seatingSections()
    {
        return $this->hasMany(SeatingSection::class);
    }

    /**
     * Liefert den Anzeigetext des Ortes.
     *
     * @return string Anzeigetext des Ortes.
     */
    public function atText()
    {
        $atText = $this->at_text;
        $name = $this->name;

        return is_string($atText) && $atText !== ''
            ? $atText
            : '('.(is_string($name) ? $name : '').')';
    }

    /**
     * Liefert den vollständigen Ortsnamen mit dem Namen der Gemeinde.
     *
     * @return string Vollständiger Ortsname.
     */
    public function getFullNameAttribute()
    {
        $city = $this->city;
        if ($city === null) {
            return '';
        }
        $name = is_string($this->name) ? $this->name : '';
        $cityName = is_string($city->name) ? $city->name : '';
        if ($cityName !== '' && ! Str::contains($name, $cityName)) {
            $name .= ' '.$cityName;
        }

        return $name;
    }
}
