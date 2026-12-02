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

namespace Database\Factories\Seating;

use App\Models\Seating\SeatingRow;
use App\Models\Seating\SeatingSection;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SeatingRow> */
class SeatingRowFactory extends Factory
{
    protected $model = SeatingRow::class;

    /**
     * Erzeugt eine Sitzreihe in einem neu angelegten Sitzbereich mit zehn bis fünfzig Plätzen, einer Teilung und einer zufälligen Farbe.
     *
     * @return array<string, mixed> Attribute für eine Sitzreihe
     */
    public function definition()
    {
        return [
            'seating_section_id' => SeatingSection::factory(),
            'title' => str_pad((string) fake()->numberBetween(1, 50), 2, '0', STR_PAD_LEFT),
            'seats' => fake()->numberBetween(10, 50),
            'divides_into' => 1,
            'spacing' => 0,
            'split' => '1,2',
            'color' => fake()->hexColor(),
        ];
    }
}
