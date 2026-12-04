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

namespace App\Traits;

use App\Models\Places\City;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Stellt Abfragen für Kirchengemeinden bereit.
 *
 * Die Scopes akzeptieren Gemeindobjekte oder deren IDs und schließen bei Organisationen
 * automatisch die zugehörigen Kindergemeinden ein.
 */
trait HasCityScopes
{
    /**
     * Scope a query to filter by given cities.
     *
     * If a city has is_org=true, child cities will be included
     *
     * @param  Builder<static>  $query  Query being filtered.
     * @param  mixed  $cities  An array or collection of cities, each having an id property.
     * @return Builder<static>
     */
    public function scopeInCities(Builder $query, $cities)
    {
        $normalizedCities = is_string($cities) ? [$cities] : $cities;
        /** @var array<array-key, City|int|string>|Collection<array-key, City|int|string> $cityList */
        $cityList = $normalizedCities;
        $cityIds = collect();
        $organizationCityIds = collect();
        foreach ($cityList as $key => $city) {
            $cityList[$key] = $city = ($city instanceof City ? $city : City::query()->findOrFail((int) $city));
            $cityIds->push($city->id);
            if ((bool) $city->is_org) {
                $organizationCityIds->push($city->id);
            }
        }
        if ($organizationCityIds->isNotEmpty()) {
            $cityIds = $cityIds->merge(
                City::query()->whereIn('parent_id', $organizationCityIds)->pluck('id')
            );
        }

        return $query->whereIn('city_id', $cityIds);
    }

    /**
     * Scope a query to filter by a given city
     *
     * If the city has is_org=true, child cities will be included
     *
     * @param  Builder<static>  $query  Query being filtered.
     * @param  City|int|string  $city  A city object or id.
     * @return Builder<static>
     */
    public function scopeInCity(Builder $query, $city)
    {
        $resolvedCity = $city instanceof City ? $city : City::query()->findOrFail((int) $city);
        if ((bool) $resolvedCity->is_org) {
            return $this->scopeInCities($query, [$resolvedCity->id]);
        }

        return $query->where('city_id', $resolvedCity->id);
    }
}
