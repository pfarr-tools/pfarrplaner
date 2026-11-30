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

namespace App\Http\Resources;

use App\Models\Places\City;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Serialize a user for API responses.
 *
 * @property int $id
 * @property string|null $image
 * @property string $email
 * @property string $first_name
 * @property string $last_name
 * @property Collection<int, City> $cities
 * @property mixed $sortedCities
 * @property Collection<int, City> $writableCities
 * @property bool $isOfficialUser
 * @property bool $isLocalAdmin
 * @property bool $isAdmin
 * @property bool $isSuperAdmin
 * @property bool $isPastor
 *
 * @method string fullName(bool $withTitle = false)
 * @method \Illuminate\Support\Collection<int, \App\Models\Places\City> getSortedCities()
 */
class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request)
    {
        $sortedCities = $this->getSortedCities()->pluck('id');

        return [
            'id' => $this->id,
            'name' => $this->fullName(),
            'image' => $this->image,
            'email' => $this->email,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'cities' => $this->cities->pluck('id'),
            'sortedCities' => $this->sortedCities,
            'writableCities' => $this->writableCities->pluck('id'),
            'hiddenCities' => $this->cities->reject(function (City $item) use ($sortedCities) {
                return $sortedCities->contains($item->id);
            }),
            'isOfficialUser' => $this->isOfficialUser,
            'isLocalAdmin' => $this->isLocalAdmin,
            'isAdmin' => $this->isAdmin,
            'isSuperAdmin' => $this->isSuperAdmin,
            'isPastor' => $this->isPastor,
        ];
    }
}
