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

use App\Actions\Pool\CreatePool;
use App\Actions\Pool\UpdatePool;
use App\Models\Leave\Pool;
use App\Models\People\User;
use App\Models\Places\City;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\AbstractModelFeatureTest;

class PoolFeatureTest extends AbstractModelFeatureTest
{
    use RefreshDatabase;

    protected $modelClass = Pool::class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testUser->assignRole(RoleService::ROLE_SUPER_ADMIN);
    }

    /**
     * The pool editor must not depend on the removed legacy users.name column.
     */
    public function test_editor_loads_without_legacy_user_name_column(): void
    {
        $pool = Pool::factory()->create();

        $this->actingAs($this->testUser)
            ->get(route(Pool::getSingleRouteName('web', 'edit'), $pool->id))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component(Pool::getVuePath('editor'))
                ->has('people')
                ->etc()
            );
    }

    /** A superadmin can choose every city and person when editing a pool. */
    public function test_super_admin_pool_editor_includes_all_cities_and_people(): void
    {
        $assignedCity = City::factory()->create(['name' => 'Assigned city']);
        $otherCity = City::factory()->create(['name' => 'Other city']);
        $this->testUser->cities()->attach($assignedCity->id, ['permission' => 'r']);

        $assignedPerson = User::factory()->create([
            'first_name' => 'Assigned',
            'last_name' => 'Person',
        ]);
        $otherPerson = User::factory()->create([
            'first_name' => 'Other',
            'last_name' => 'Person',
        ]);
        $assignedPerson->cityScopes()->attach($assignedCity->id);
        $otherPerson->cityScopes()->attach($otherCity->id);

        $this->actingAs($this->testUser)
            ->get(route(Pool::getSingleRouteName('web', 'create')))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('cities', function (iterable $cities) use ($assignedCity, $otherCity): bool {
                    /** @var iterable<array-key, array{id: int}> $cities */
                    return collect($cities)->pluck('id')->sort()->values()->all()
                        === collect([$assignedCity->id, $otherCity->id])->sort()->values()->all();
                })
                ->where('people', function (iterable $people) use ($assignedPerson, $otherPerson): bool {
                    /** @var iterable<array-key, array{id: int}> $people */
                    return collect($people)->pluck('id')->sort()->values()->all()
                        === collect([$this->testUser->id, $assignedPerson->id, $otherPerson->id])->sort()->values()->all();
                })
            );
    }

    /** A pastor sees only cities and people visible through their own cities. */
    public function test_non_super_admin_pool_editor_remains_limited_to_visible_records(): void
    {
        $visibleCity = City::factory()->create(['name' => 'Visible city']);
        $hiddenCity = City::factory()->create(['name' => 'Hidden city']);
        $pastor = User::factory()->create();
        $pastor->assignRole(RoleService::ROLE_PASTOR);
        $pastor->cities()->attach($visibleCity->id, ['permission' => 'r']);

        $visiblePerson = User::factory()->create([
            'first_name' => 'Visible',
            'last_name' => 'Person',
        ]);
        $hiddenPerson = User::factory()->create([
            'first_name' => 'Hidden',
            'last_name' => 'Person',
        ]);
        $visiblePerson->cityScopes()->attach($visibleCity->id);
        $hiddenPerson->cityScopes()->attach($hiddenCity->id);

        $this->actingAs($pastor)
            ->get(route(Pool::getSingleRouteName('web', 'create')))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('cities', function (iterable $cities) use ($visibleCity): bool {
                    /** @var iterable<array-key, array{id: int}> $cities */
                    return collect($cities)->pluck('id')->all() === [$visibleCity->id];
                })
                ->where('people', function (iterable $people) use ($visiblePerson): bool {
                    /** @var iterable<array-key, array{id: int}> $people */
                    return collect($people)->pluck('id')->all() === [$visiblePerson->id];
                })
            );
    }

    /** The groupable flag survives a database reload. */
    public function test_groupable_flag_is_persisted(): void
    {
        $pool = Pool::factory()->create(['groupable' => true]);

        $freshPool = $pool->fresh();
        $this->assertNotNull($freshPool);
        $this->assertTrue($freshPool->groupable);
    }

    /** A failure during pool creation must roll back the inserted pool row. */
    public function test_create_pool_rolls_back_when_a_model_event_fails(): void
    {
        $eventName = 'eloquent.created: '.Pool::class;
        Event::listen($eventName, static function (): never {
            throw new \Error('Simulated pool creation failure.');
        });

        try {
            app(CreatePool::class)->create($this->testUser, ['name' => 'Transient pool']);
        } catch (\Error $exception) {
            $this->assertSame('Simulated pool creation failure.', $exception->getMessage());
        } finally {
            Event::forget($eventName);
        }

        $this->assertDatabaseMissing('pools', ['name' => 'Transient pool']);
    }

    /** A failure during pool update must roll back the changed pool row. */
    public function test_update_pool_rolls_back_when_a_model_event_fails(): void
    {
        $pool = Pool::factory()->create(['name' => 'Original pool']);
        $eventName = 'eloquent.updated: '.Pool::class;
        Event::listen($eventName, static function (): never {
            throw new \Error('Simulated pool update failure.');
        });

        try {
            app(UpdatePool::class)->update($this->testUser, $pool, ['name' => 'Changed pool']);
        } catch (\Error $exception) {
            $this->assertSame('Simulated pool update failure.', $exception->getMessage());
        } finally {
            Event::forget($eventName);
        }

        $this->assertDatabaseHas('pools', ['id' => $pool->id, 'name' => 'Original pool']);
    }
}
