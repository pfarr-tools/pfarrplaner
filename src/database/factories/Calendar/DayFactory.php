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

namespace Database\Factories\Calendar;

use App\Models\Calendar\Day;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Day> */
class DayFactory extends Factory
{
    protected $model = Day::class;

    /**
     * Erzeugt einen Kalendertag mit zufälligem Datum im Format d.m.Y, einem der zulässigen Tagestypen sowie Bezeichnung und Beschreibung.
     *
     * @return array<string, mixed> Attribute für einen Kalendertag
     */
    public function definition()
    {
        return [
            'date' => (new Carbon(fake()->date()))->format('d.m.Y'),
            'day_type' => fake()->randomElement(
                [Day::DAY_TYPE_DEFAULT, Day::DAY_TYPE_LIMITED]
            ),
            'name' => fake()->randomAscii,
            'description' => fake()->randomAscii,
        ];
    }
}
