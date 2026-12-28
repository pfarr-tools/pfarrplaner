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

namespace Tests\Feature;

use App\Models\Places\City;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\AbstractModelFeatureTest;

class CityFeatureTest extends AbstractModelFeatureTest
{
    use RefreshDatabase;

    /**
     * Modellklasse, deren Inertia-Seiten dieser Test prüft.
     *
     * @var class-string<City>
     */
    protected $modelClass = City::class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testUser->assignRole(RoleService::ROLE_SUPER_ADMIN);
    }

    /**
     * City editing exposes the signed offerings URL and its QR image URL.
     */
    public function test_city_editor_exposes_public_offerings_links(): void
    {
        $city = City::factory()->create();
        $offeringsUrl = URL::signedRoute('offerings.public', ['city' => $city]);
        $offeringsQrUrl = route('offerings.qr', ['city' => $city]);

        $this->actingAs($this->testUser)->get(route('admin.city.edit', ['modelId' => $city->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('offeringsUrl', $offeringsUrl)
                ->where('offeringsQrUrl', $offeringsQrUrl));
    }

    /**
     * Der Gemeinde-Editor erhält den Konfigurationszustand der Google-Integration.
     */
    public function test_city_editor_exposes_google_configuration_state(): void
    {
        $city = City::factory()->create();
        config([
            'google.client_id' => 'test-client-id',
            'google.client_secret' => 'test-client-secret',
        ]);

        $this->actingAs($this->testUser)->get(route('admin.city.edit', ['modelId' => $city->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('googleConfigured', true)
                ->where('streams', [])
                ->where('youtubeStreamsError', false));

        config([
            'google.client_id' => null,
            'google.client_secret' => null,
        ]);

        $this->actingAs($this->testUser)->get(route('admin.city.edit', ['modelId' => $city->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('googleConfigured', false)
                ->where('streams', [])
                ->where('youtubeStreamsError', false));
    }
}
