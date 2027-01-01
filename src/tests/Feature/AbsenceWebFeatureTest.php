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

use App\Audit\DomainHistoryService;
use App\Http\Controllers\AbsenceController;
use App\Models\Leave\Absence;
use App\Models\Leave\Pool;
use App\Models\Leave\Poolmaster;
use App\Models\Leave\Replacement;
use App\Models\People\User;
use App\Models\Places\City;
use App\Services\RoleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AbsenceWebFeatureTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->user->assignRole(RoleService::ROLE_SUPER_ADMIN);
    }

    public function test_index_loads(): void
    {
        Absence::factory()->create([
            'user_id' => $this->user->id,
            'from' => Carbon::now()->startOfMonth(),
            'to' => Carbon::now()->startOfMonth(),
        ]);

        $this->actingAs($this->user)
            ->get(route('absences.index', ['year' => date('Y'), 'month' => date('m')]))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->component('Absences/Planner'));
    }

    public function test_web_update_uses_transition_service_and_records_history_once(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $owner->vacationAdmins()->attach($admin->id, ['relation' => 'vacation_admin']);
        $absence = Absence::factory()->create([
            'user_id' => $owner->id,
            'workflow_status' => Absence::STATUS_NEW,
            'from' => Carbon::parse('2026-08-01', 'Europe/Berlin'),
            'to' => Carbon::parse('2026-08-02', 'Europe/Berlin'),
            'reason' => 'Urlaub',
        ]);

        $this->actingAs($admin)
            ->patch(route('absence.update', $absence->id), [
                'id' => $absence->id,
                'from' => '01.08.2026',
                'to' => '02.08.2026',
                'reason' => 'Urlaub',
                'workflow_status' => Absence::STATUS_CHECKED,
                'admin_notes' => 'Geprüft',
            ])
            ->assertRedirect();

        $fresh = $absence->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame(Absence::STATUS_CHECKED, $fresh->workflow_status);
        $this->assertSame($admin->id, $fresh->admin_id);
        $history = app(DomainHistoryService::class)->forSubject('absence', $absence->id);
        $this->assertCount(1, $history);
        $entry = $history->first();
        $this->assertNotNull($entry);
        $this->assertSame('workflow_transition', $entry->decision);
        $this->assertSame('Geprüft', $entry->reason);
    }

    /** A secretary without the dedicated permission cannot see pastors from assigned pools. */
    public function test_secretary_without_pastor_visibility_permission_cannot_see_pool_pastors(): void
    {
        $secretary = User::factory()->create(['manage_absences' => true]);
        $pastor = User::factory()->create();
        $secretary->visiblePools()->attach(Pool::factory()->create());
        $pastor->pools()->attach($secretary->visiblePools->first());

        $this->assertFalse($secretary->getViewableAbsenceUsers()->contains('id', $pastor->id));
    }

    /** Assigned pools form a deduplicated union for authorized non-pastors. */
    public function test_authorized_secretary_sees_pastors_from_all_assigned_pools_once(): void
    {
        $permission = Permission::findOrCreate('pfarrer_urlaub_lesen', 'web');
        $secretary = User::factory()->create(['manage_absences' => true]);
        $secretary->givePermissionTo($permission);
        $poolA = Pool::factory()->create();
        $poolB = Pool::factory()->create();
        $pastorA = User::factory()->create();
        $pastorB = User::factory()->create();
        $pastorBoth = User::factory()->create();
        $pastorA->assignRole(RoleService::ROLE_PASTOR);
        $pastorB->assignRole(RoleService::ROLE_PASTOR);
        $pastorBoth->assignRole(RoleService::ROLE_PASTOR);
        $secretary->visiblePools()->attach([$poolA->id, $poolB->id]);
        $pastorA->pools()->attach($poolA);
        $pastorB->pools()->attach($poolB);
        $pastorBoth->pools()->attach([$poolA->id, $poolB->id]);

        $visibleIds = $secretary->getViewableAbsenceUsers()->pluck('id');

        $this->assertTrue($visibleIds->contains($pastorA->id));
        $this->assertTrue($visibleIds->contains($pastorB->id));
        $this->assertTrue($visibleIds->contains($pastorBoth->id));
        $this->assertCount($visibleIds->unique()->count(), $visibleIds);
    }

    /** Pastors gain visibility of fellow pastors sharing a pool. */
    public function test_pastor_sees_fellow_pastor_from_shared_pool(): void
    {
        $pastor = User::factory()->create(['manage_absences' => true]);
        $pastor->assignRole(RoleService::ROLE_PASTOR);
        $fellowPastor = User::factory()->create();
        $fellowPastor->assignRole(RoleService::ROLE_PASTOR);
        $pool = Pool::factory()->create();
        $pastor->pools()->attach($pool);
        $fellowPastor->pools()->attach($pool);

        $this->assertTrue($pastor->getViewableAbsenceUsers()->contains('id', $fellowPastor->id));
    }

    public function test_editor_loads(): void
    {
        $absence = Absence::factory()->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user)
            ->get(route('absence.edit', $absence->id))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->component('Absences/AbsenceEditor'));
    }

    public function test_delete_removes_absence_and_redirects_to_planner(): void
    {
        $absence = Absence::factory()->create(['user_id' => $this->user->id]);

        $response = $this->actingAs($this->user)
            ->delete(route('absence.destroy', $absence), [
                'month' => 8,
                'year' => 2026,
            ]);

        $response->assertRedirect(route('absences.index', ['month' => 8, 'year' => 2026]));
        $this->assertSoftDeleted($absence);
    }

    public function test_create_persists_single_day_absence_and_redirects_to_editor(): void
    {
        $this->actingAs($this->user);

        /** @var AbsenceController $controller */
        $controller = app(AbsenceController::class);
        $request = Request::create('/absences/2026/8/'.$this->user->id.'/2/create', 'GET');
        $request->setUserResolver(fn () => $this->user);

        $response = $controller->create($request, 2026, 8, $this->user, 2);

        $absence = Absence::latest('id')->first();

        $this->assertNotNull($absence);
        $this->assertSame($this->user->id, $absence->user_id);
        $this->assertSame('Urlaub', $absence->reason);
        $this->assertSame('2026-08-02 00:00:00', Carbon::parse($absence->from)->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-08-02 00:00:00', Carbon::parse($absence->to)->utc()->format('Y-m-d H:i:s'));
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(route('absence.edit', $absence->id), $response->getTargetUrl());
    }

    public function test_create_persists_selected_date_range_in_utc_and_redirects_to_editor(): void
    {
        $this->actingAs($this->user);

        /** @var AbsenceController $controller */
        $controller = app(AbsenceController::class);
        $request = Request::create('/absences/2026/8/'.$this->user->id.'/2/create', 'GET', [
            'fromDate' => '2026-08-02',
            'toDate' => '2026-08-03',
        ]);
        $request->setUserResolver(fn () => $this->user);

        $response = $controller->create($request, 2026, 8, $this->user, 2);

        $absence = Absence::latest('id')->first();

        $this->assertNotNull($absence);
        $this->assertSame('2026-08-02 00:00:00', Carbon::parse($absence->from)->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-08-03 00:00:00', Carbon::parse($absence->to)->utc()->format('Y-m-d H:i:s'));
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(route('absence.edit', $absence->id), $response->getTargetUrl());
    }

    public function test_create_marks_the_editor_as_a_new_absence_once(): void
    {
        $this->user->update(['needs_replacement' => true]);

        $this->actingAs($this->user)
            ->followingRedirects()
            ->get(route('absence.create', [2026, 8, $this->user->id, 2]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Absences/AbsenceEditor')
                ->where('isNewAbsence', true));

        $this->actingAs($this->user)
            ->get(route('absence.edit', Absence::query()->withoutEagerLoads()->latest('id')->firstOrFail()->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('isNewAbsence', false));
    }

    public function test_store_marks_the_editor_as_a_new_absence_once(): void
    {
        $this->user->update(['needs_replacement' => true]);

        $this->actingAs($this->user)
            ->followingRedirects()
            ->post(route('absence.store'), [
                'user_id' => $this->user->id,
                'from' => '2026-08-01T22:00:00.000Z',
                'to' => '2026-08-03T21:59:59.000Z',
                'reason' => 'Urlaub',
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Absences/AbsenceEditor')
                ->where('isNewAbsence', true));

        $absence = Absence::query()->withoutEagerLoads()->latest('id')->firstOrFail();
        $replacementUser = User::factory()->create();
        $this->actingAs($this->user)
            ->patch(route('absence.update', $absence->id), [
                'id' => $absence->id,
                'from' => '2026-08-01T22:00:00.000Z',
                'to' => '2026-08-03T21:59:59.000Z',
                'reason' => 'Urlaub',
                'replacements' => [[
                    'from' => '2026-08-01T22:00:00.000Z',
                    'to' => '2026-08-03T21:59:59.000Z',
                    'pool_id' => null,
                    'users' => [$replacementUser->id],
                    'range' => ['2026-08-01T22:00:00.000Z', '2026-08-03T21:59:59.000Z'],
                ]],
            ])
            ->assertRedirect();

        $replacement = $absence->replacements()->firstOrFail();
        $this->assertSame('2026-08-02', $replacement->getRawOriginal('from'));
        $this->assertSame('2026-08-03', $replacement->getRawOriginal('to'));

        $this->actingAs($this->user)
            ->get(route('absence.edit', $absence->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('isNewAbsence', false));
    }

    public function test_planner_days_limits_multi_month_absence_to_visible_month(): void
    {
        $city = City::factory()->create();
        $this->user->update(['manage_absences' => 1]);
        $this->user->cities()->attach($city->id, ['permission' => 'a']);
        $this->user->homeCities()->attach($city->id);

        Absence::factory()->create([
            'user_id' => $this->user->id,
            'from' => Carbon::create(2026, 8, 22, 0, 0, 0),
            'to' => Carbon::create(2026, 9, 12, 0, 0, 0),
            'reason' => 'Urlaub',
        ]);

        $this->actingAs($this->user);

        /** @var AbsenceController $controller */
        $controller = app(AbsenceController::class);

        /** @var array<int, array{duration: int, show: bool}> $augustPayload */
        $augustPayload = $controller->days('2026-08', $this->user)->getData(true);
        $this->assertSame(10, $augustPayload[22]['duration']);
        $this->assertTrue($augustPayload[22]['show']);
        $this->assertFalse($augustPayload[31]['show']);

        /** @var array<int, array{duration: int, show: bool}> $septemberPayload */
        $septemberPayload = $controller->days('2026-09', $this->user)->getData(true);
        $this->assertSame(12, $septemberPayload[1]['duration']);
        $this->assertTrue($septemberPayload[1]['show']);
        $this->assertFalse($septemberPayload[12]['show']);
    }

    public function test_planner_prefers_real_absence_over_overlapping_poolmaster_entry(): void
    {
        $city = City::factory()->create();
        $pool = Pool::factory()->create(['name' => 'Oberes Gaeu']);
        $this->user->update(['manage_absences' => 1]);
        $this->user->cities()->attach($city->id, ['permission' => 'a']);
        $this->user->homeCities()->attach($city->id);

        $absence = Absence::factory()->create([
            'user_id' => $this->user->id,
            'from' => Carbon::create(2026, 8, 22, 0, 0, 0),
            'to' => Carbon::create(2026, 9, 12, 0, 0, 0),
            'reason' => 'Urlaub',
        ]);

        Poolmaster::factory()->create([
            'pool_id' => $pool->id,
            'user_id' => $this->user->id,
            'start' => '2026-08-22',
            'end' => '2026-08-31',
        ]);

        $this->actingAs($this->user);

        /** @var AbsenceController $controller */
        $controller = app(AbsenceController::class);
        /** @var array<int, array{absence: array{id: int, reason: string}}> $augustPayload */
        $augustPayload = $controller->days('2026-08', $this->user)->getData(true);

        $this->assertSame($absence->id, $augustPayload[22]['absence']['id']);
        $this->assertSame('Urlaub', $augustPayload[22]['absence']['reason']);
        $this->assertArrayNotHasKey('poolmaster', $augustPayload[22]['absence']);
    }

    public function test_planner_splits_poolmaster_entry_around_real_absence(): void
    {
        $city = City::factory()->create();
        $pool = Pool::factory()->create(['name' => 'Oberes Gaeu']);
        $this->user->update(['manage_absences' => 1]);
        $this->user->cities()->attach($city->id, ['permission' => 'a']);
        $this->user->homeCities()->attach($city->id);

        $absence = Absence::factory()->create([
            'user_id' => $this->user->id,
            'from' => Carbon::create(2026, 8, 22, 0, 0, 0),
            'to' => Carbon::create(2026, 9, 12, 0, 0, 0),
            'reason' => 'Urlaub',
        ]);

        Poolmaster::factory()->create([
            'pool_id' => $pool->id,
            'user_id' => $this->user->id,
            'start' => '2026-08-01',
            'end' => '2026-08-31',
        ]);

        $this->actingAs($this->user);

        /** @var AbsenceController $controller */
        $controller = app(AbsenceController::class);
        /** @var array<int, array{absence: array{id: int, poolmaster: bool}, duration: int}> $augustPayload */
        $augustPayload = $controller->days('2026-08', $this->user)->getData(true);

        $this->assertTrue($augustPayload[1]['absence']['poolmaster']);
        $this->assertSame(21, $augustPayload[1]['duration']);
        $this->assertSame($absence->id, $augustPayload[22]['absence']['id']);
        $this->assertSame(10, $augustPayload[22]['duration']);
    }

    public function test_replacement_text_skips_absent_user_as_poolmaster(): void
    {
        $pool = Pool::factory()->create(['name' => 'Oberes Gaeu']);
        $otherUser = User::factory()->create(['first_name' => 'Rainer', 'last_name' => 'Holweger']);
        $absence = Absence::factory()->create([
            'user_id' => $this->user->id,
            'from' => '2026-08-22',
            'to' => '2026-09-12',
            'reason' => 'Urlaub',
        ]);

        Replacement::create([
            'absence_id' => $absence->id,
            'from' => '2026-08-22T00:00:00+02:00',
            'to' => '2026-09-12T23:59:59+02:00',
            'pool_id' => $pool->id,
        ]);

        Poolmaster::factory()->create([
            'pool_id' => $pool->id,
            'user_id' => $this->user->id,
            'start' => '2026-08-22',
            'end' => '2026-08-31',
        ]);

        Poolmaster::factory()->create([
            'pool_id' => $pool->id,
            'user_id' => $otherUser->id,
            'start' => '2026-08-22',
            'end' => '2026-09-12',
        ]);

        $refreshedAbsence = $absence->fresh();
        $this->assertNotNull($refreshedAbsence);
        $text = $refreshedAbsence->replacementText();

        $this->assertStringContainsString('Rainer Holweger', $text);
        $this->assertStringNotContainsString('Thomas Cornelius', $text);
    }

    public function test_replacement_text_does_not_lazy_load_absence_relation(): void
    {
        $pool = Pool::factory()->create(['name' => 'Oberes Gaeu']);
        $absence = Absence::factory()->create([
            'user_id' => $this->user->id,
            'from' => '2026-08-22',
            'to' => '2026-09-12',
            'reason' => 'Urlaub',
        ]);

        $replacement = Replacement::create([
            'absence_id' => $absence->id,
            'from' => '2026-08-22',
            'to' => '2026-09-12',
            'pool_id' => $pool->id,
        ]);

        $replacement = Replacement::with('pool')->findOrFail($replacement->id);
        $this->assertFalse($replacement->relationLoaded('absence'));

        $replacement->toText();

        $this->assertFalse($replacement->relationLoaded('absence'));
    }
}
