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
use App\Architecture\ModuleRegistry;
use App\Models\Leave\Absence;
use App\Models\Leave\Pool;
use App\Models\Leave\Replacement;
use App\Models\People\User;
use App\Models\Places\City;
use App\Services\RoleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\AbstractCrudFeatureTest;

class PoolFeatureTest extends AbstractCrudFeatureTest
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

        $definition = app(ModuleRegistry::class)->definitionFor(Pool::class);
        $editRoute = route($definition->routeName('web', 'edit'), $pool->id);
        $editorComponent = $definition->requireVuePath('editor');
        $this->actingAs($this->testUser)
            ->get($editRoute)
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component($editorComponent)
                ->has('people')
                ->etc()
            );
    }

    /** The generated public pool link is available to guests and renders assigned pastors. */
    public function test_public_pool_link_renders_for_a_guest(): void
    {
        $pool = Pool::factory()->create(['name' => 'Bestattungspool']);
        $city = City::factory()->create(['name' => 'Beispielstadt']);
        $pool->cities()->attach($city);
        $pastor = User::factory()->create([
            'first_name' => 'Mara',
            'last_name' => 'Beispiel',
            'office' => 'Pfarramt Beispielstadt',
            'phone' => '07123 12345',
            'email' => 'mara@example.test',
        ]);
        $pastor->assignRole(RoleService::ROLE_PASTOR);
        $pastor->homeCities()->attach($city);

        $this->get(route('pool.public', $pool->slug))
            ->assertOk()
            ->assertSee('Ansprechpartner für: Bestattungspool')
            ->assertSee('Beispielstadt')
            ->assertSee('Mara Beispiel');
    }

    /** The public page includes released absences without disclosing their internal reasons. */
    public function test_public_pool_link_shows_only_released_absences(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 12:00:00'));

        $pool = Pool::factory()->create(['name' => 'Bestattungspool']);
        $city = City::factory()->create(['name' => 'Beispielstadt']);
        $pool->cities()->attach($city);
        $pastor = User::factory()->create([
            'first_name' => 'Mara',
            'last_name' => 'Beispiel',
        ]);
        $pastor->assignRole(RoleService::ROLE_PASTOR);
        $pastor->homeCities()->attach($city);
        $foreignCity = City::factory()->create(['name' => 'Fremdstadt']);
        $foreignPastor = User::factory()->create([
            'first_name' => 'Fremde',
            'last_name' => 'Person',
        ]);
        $foreignPastor->assignRole(RoleService::ROLE_PASTOR);
        $foreignPastor->homeCities()->attach($foreignCity);

        $approvedFrom = now()->addDays(2);
        $approvedTo = now()->addDays(3);
        $approvedAbsence = Absence::factory()->create([
            'user_id' => $pastor->id,
            'from' => $approvedFrom->toDateString(),
            'to' => $approvedTo->toDateString(),
            'reason' => 'INTERNAL_APPROVED_REASON',
            'workflow_status' => Absence::STATUS_APPROVED,
        ]);
        $replacementPool = Pool::factory()->create([
            'name' => 'Zentrale Stelle',
            'contact' => 'Rufbereitschaft',
            'office' => 'Dekanatamt',
            'phone' => '07123 98765',
            'email' => 'rufbereitschaft@example.test',
        ]);
        Replacement::factory()->create([
            'absence_id' => $approvedAbsence->id,
            'from' => $approvedFrom->toDateString(),
            'to' => $approvedTo->toDateString(),
            'pool_id' => $replacementPool->id,
        ]);
        $pendingFrom = now()->addDays(4);
        Absence::factory()->create([
            'user_id' => $pastor->id,
            'from' => $pendingFrom->toDateString(),
            'to' => now()->addDays(5)->toDateString(),
            'reason' => 'INTERNAL_PENDING_REASON',
            'workflow_status' => Absence::STATUS_NEW,
        ]);

        $this->get(route('pool.public', $pool->slug))
            ->assertOk()
            ->assertSee($approvedFrom->format('d.m.').' - '.$approvedTo->format('d.m.Y'))
            ->assertSee('Rufbereitschaft')
            ->assertSee('rufbereitschaft@example.test')
            ->assertDontSee($pendingFrom->format('d.m.'))
            ->assertDontSee('Fremde Person')
            ->assertDontSee('INTERNAL_APPROVED_REASON')
            ->assertDontSee('INTERNAL_PENDING_REASON');
    }

    /** An empty pool is a valid public page and unknown pool slugs return 404. */
    public function test_public_pool_link_handles_empty_and_unknown_pools(): void
    {
        $pool = Pool::factory()->create(['name' => 'Leerer Pool']);

        $this->get(route('pool.public', $pool->slug))
            ->assertOk()
            ->assertSee('Leerer Pool');

        $this->get('/pool/unbekannter-pool')->assertNotFound();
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
            ->get(route(app(ModuleRegistry::class)->definitionFor(Pool::class)->routeName('web', 'create')))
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
            ->get(route(app(ModuleRegistry::class)->definitionFor(Pool::class)->routeName('web', 'create')))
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
