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

namespace Database\Factories\Leave;

use App\Models\Leave\Absence;
use App\Models\People\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Absence> */
class AbsenceFactory extends Factory
{
    protected $model = Absence::class;

    /**
     * Erzeugt eine Abwesenheit mit einem Beginn in einem Monat, einem Ende in zwei Monaten, einer Begründung und einem Benutzer.
     *
     * @return array<string, mixed> Attribute für eine Abwesenheit
     */
    public function definition(): array
    {
        return [
            'from' => fake()->dateTimeBetween('now', '+1 month')->format('Y-m-d'),
            'to' => fake()->dateTimeBetween('+1 month', '+2 months')->format('Y-m-d'),
            'user_id' => User::factory(),
            'reason' => fake()->sentence(),
        ];
    }
}
