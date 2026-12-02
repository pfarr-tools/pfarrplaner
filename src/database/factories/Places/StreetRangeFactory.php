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

namespace Database\Factories\Places;

use App\Models\Parish;
use App\Models\Places\StreetRange;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StreetRange> */
class StreetRangeFactory extends Factory
{
    protected $model = StreetRange::class;

    /**
     * Erzeugt einen Straßenbereich mit Straßenname, geraden und ungeraden Hausnummernbereichen, zugeordnet zu einer Kirchengemeinde.
     *
     * @return array<string, mixed> Attribute für einen Straßenbereich
     */
    public function definition(): array
    {
        return [
            'parish_id' => Parish::factory(),
            'name' => $this->faker->streetName(),
            'odd_start' => 1,
            'odd_end' => 19,
            'even_start' => 2,
            'even_end' => 20,
        ];
    }
}
