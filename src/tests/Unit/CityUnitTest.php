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

namespace Tests\Unit;

use App\Models\Places\City;
use App\Services\RoleService;
use Tests\AbstractModelUnitTest;

class CityUnitTest extends AbstractModelUnitTest
{
    /** @var class-string<City> Model class exercised by this test. */
    protected $modelClass = City::class;

    /**
     * Verify that the city factory persists a new municipality.
     */
    public function test_city_factory_creates_a_city(): void
    {
        City::factory()->create();
        self::assertSame(1, City::query()->count());
    }

    protected function setUp(): void
    {
        parent::setUp(); //
        $this->testUser->assignRole(RoleService::ROLE_SUPER_ADMIN);
    }
}
