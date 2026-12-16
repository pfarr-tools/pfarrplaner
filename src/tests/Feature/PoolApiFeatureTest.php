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

use App\Models\Leave\Absence;
use App\Models\Leave\Pool;
use App\Models\Leave\Poolmaster;
use App\Models\People\User;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PoolApiFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return void
     */
    public function test_poolmasters_returns_day_map()
    {
        $pool = Pool::factory()->create();
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.pool.poolmasters', ['pool' => $pool->id, 'date' => '2024-01']));

        $response->assertOk();
        $this->assertIsArray($response->json());
    }

    /**
     * @return void
     */
    public function test_poolmasters_returns404_for_missing_pool()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.pool.poolmasters', ['pool' => 999999, 'date' => '2024-01']));
        $response->assertNotFound();
    }

    /**
     * @return void
     */
    public function test_mastered_returns_user_data()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.pools.mastered', ['user' => $user->id, 'date' => '2024-01-15']));

        $response->assertOk();
        $response->assertJsonStructure(['users', 'period']);
    }

    /**
     * @return void
     */
    public function test_mastered_returns404_for_missing_user()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.pools.mastered', ['user' => 999999, 'date' => '2024-01-15']));
        $response->assertNotFound();
    }

    /**
     * @return void
     */
    public function test_poolmasters_requires_auth()
    {
        $pool = Pool::factory()->create();

        $response = $this->getJson(route('api.pool.poolmasters', ['pool' => $pool->id, 'date' => '2024-01']));

        $response->assertUnauthorized();
    }

    /**
     * @return void
     */
    public function test_mastered_requires_auth()
    {
        $user = User::factory()->create();

        $response = $this->getJson(route('api.pools.mastered', ['user' => $user->id, 'date' => '2024-01-15']));

        $response->assertUnauthorized();
    }

    /**
     * @return void
     */
    public function test_period_poolmasters_returns_overlapping_assignments_for_the_absence_users_pools()
    {
        $pool = Pool::factory()->create();
        $otherPool = Pool::factory()->create();
        $targetUser = User::factory()->create();
        $targetUser->pools()->attach($pool);
        $absence = Absence::factory()->create(['user_id' => $targetUser->id]);
        $poolmaster = Poolmaster::factory()->create([
            'pool_id' => $pool->id,
            'start' => '2026-06-10',
            'end' => '2026-06-15',
        ]);
        Poolmaster::factory()->create([
            'pool_id' => $pool->id,
            'start' => '2026-06-20',
            'end' => '2026-06-25',
        ]);
        Poolmaster::factory()->create([
            'pool_id' => $otherPool->id,
            'start' => '2026-06-12',
            'end' => '2026-06-14',
        ]);

        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.absences.poolmasters.period', [
                'absence' => $absence->id,
                'from' => '2026-06-12',
                'to' => '2026-06-18',
            ]));

        $response->assertOk()->assertJsonCount(1, 'poolmasters');
        $response->assertJsonPath('poolmasters.0.id', $poolmaster->id);
        $response->assertJsonPath('poolmasters.0.pool_id', $pool->id);
        $response->assertJsonPath('poolmasters.0.start', '2026-06-10');
        $response->assertJsonPath('poolmasters.0.end', '2026-06-15');
    }

    /**
     * @return void
     */
    public function test_period_poolmasters_requires_authentication()
    {
        $response = $this->getJson(route('api.absences.poolmasters.period', [
            'absence' => 1,
            'from' => '2026-06-12',
            'to' => '2026-06-18',
        ]));

        $response->assertUnauthorized();
    }

    /**
     * @return void
     */
    public function test_period_poolmasters_requires_access_to_the_absence()
    {
        $absence = Absence::factory()->create();
        $viewer = User::factory()->create();

        $this->actingAs($viewer, 'api')
            ->getJson(route('api.absences.poolmasters.period', [
                'absence' => $absence->id,
                'from' => '2026-06-12',
                'to' => '2026-06-18',
            ]))
            ->assertForbidden();
    }
}
