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

use App\Models\Seating\Booking;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Booking> */
class BookingFactory extends Factory
{
    protected $model = Booking::class;

    /**
     * Erzeugt eine Sitzplatzbuchung für einen Gottesdienst mit Buchungscode, Name, E-Mail-Adresse und einer Platzzahl von eins bis vier.
     *
     * Die Felder für festen Sitzplatz und Überschreibungen sind leer.
     *
     * @return array<string, mixed> Attribute für eine Buchung
     */
    public function definition(): array
    {
        return [
            'service_id' => Service::factory(),
            'code' => strtoupper(fake()->bothify('???###')),
            'name' => fake()->lastName(),
            'first_name' => fake()->firstName(),
            'contact' => fake()->email(),
            'number' => fake()->numberBetween(1, 4),
            'fixed_seat' => '',
            'override_seats' => '',
            'override_split' => '',
            'email' => fake()->safeEmail(),
        ];
    }
}
