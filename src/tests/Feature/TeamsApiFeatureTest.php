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
 */

namespace Tests\Feature;

use App\Models\People\Team;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamsApiFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return void
     */
    public function test_by_city_returns_teams_for_city()
    {
        $city = City::factory()->create();
        $user = User::factory()->create();
        Team::factory()->create(['city_id' => $city->id]);

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.teams.byCity', $city));

        $response->assertOk();
        $teams = $response->json();
        $this->assertIsArray($teams);
        $this->assertCount(1, $teams);
    }

    /**
     * @return void
     */
    public function test_by_city_returns_empty_array_for_city_with_no_teams()
    {
        $city = City::factory()->create();
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.teams.byCity', $city));

        $response->assertOk();
        $teams = $response->json();
        $this->assertIsArray($teams);
        $this->assertCount(0, $teams);
    }

    /**
     * @return void
     */
    public function test_by_city_returns404_for_missing_city()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.teams.byCity', 999999));
        $response->assertNotFound();
    }

    /**
     * @return void
     */
    public function test_by_city_requires_auth()
    {
        $city = City::factory()->create();

        $response = $this->getJson(route('api.teams.byCity', $city));

        $response->assertUnauthorized();
    }
}
