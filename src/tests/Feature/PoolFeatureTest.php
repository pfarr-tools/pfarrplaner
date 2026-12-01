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
