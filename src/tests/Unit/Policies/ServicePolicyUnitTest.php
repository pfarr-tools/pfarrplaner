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

namespace Tests\Unit\Policies;

use App\Models\Leave\Pool;
use App\Models\Leave\Poolmaster;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Policies\ServicePolicy;
use App\Services\RoleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ServicePolicyUnitTest extends TestCase
{
    use RefreshDatabase;

    private ServicePolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new ServicePolicy;
        Permission::findOrCreate('gd-bearbeiten', 'web');
        Permission::findOrCreate('gd-allgemein-bearbeiten', 'web');
        Permission::findOrCreate(RoleService::PERMISSION_PREDICANT_SERVICES_CLAIM, 'web');
    }

    public function test_view_always_returns_true(): void
    {
        $user = User::factory()->create();
        $service = Service::factory()->create();
        $this->assertTrue($this->policy->view($user, $service));
    }

    public function test_assigned_pastor_can_update_without_city_write_permission(): void
    {
        $pastor = User::factory()->create();
        $service = Service::factory()->create();
        $service->pastors()->attach($pastor->id, ['category' => 'P']);

        $this->assertTrue($this->policy->update($pastor, $service));
    }

    public function test_index_returns_false_without_permission(): void
    {
        $user = User::factory()->create();
        $this->assertFalse($this->policy->index($user));
    }

    public function test_view_any_returns_false_without_permission(): void
    {
        $user = User::factory()->create();
        $this->assertFalse($this->policy->viewAny($user));
    }

    public function test_create_returns_false_without_permission(): void
    {
        $user = User::factory()->create();
        $this->assertFalse($this->policy->create($user));
    }

    /** A user with the service edit permission and write access to its city can edit it. */
    public function test_city_writer_with_service_permission_can_update_service(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('gd-bearbeiten');
        $service = Service::factory()->create();
        $user->writableCities()->attach($service->city_id, ['permission' => 'w']);

        $this->assertTrue($this->policy->update($user, $service));
    }

    public function test_user_with_permission_can_index(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('gd-bearbeiten');
        $this->assertTrue($this->policy->index($user));
    }

    public function test_user_with_permission_can_create(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('gd-bearbeiten');
        $this->assertTrue($this->policy->create($user));
    }

    public function test_user_with_permission_can_view_any(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('gd-bearbeiten');
        $this->assertTrue($this->policy->viewAny($user));
    }

    /** A write permission for another city must not authorize service changes here. */
    public function test_city_writer_cannot_update_service_from_another_city(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('gd-bearbeiten');
        $authorizedCity = City::factory()->create();
        $service = Service::factory()->create();
        $user->writableCities()->attach($authorizedCity->getKey(), ['permission' => 'w']);

        $this->assertFalse($this->policy->update($user, $service));
    }

    /** A read-only city grant must not authorize changes to a service. */
    public function test_city_reader_cannot_update_service(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('gd-bearbeiten');
        $service = Service::factory()->create();
        $user->cities()->attach($service->city_id, ['permission' => 'r']);

        $this->assertFalse($this->policy->update($user, $service));
    }

    /** Vorlagen folgen ausschließlich dem Bearbeitungsrecht und nicht der Gemeinde. */
    public function test_template_update_requires_service_edit_permission(): void
    {
        $user = User::factory()->create();
        $template = Service::factory()->create(['date' => '1978-03-05 00:00:00']);
        $user->writableCities()->attach($template->city_id, ['permission' => 'w']);

        $this->assertFalse($this->policy->update($user, $template));

        $user->givePermissionTo('gd-bearbeiten');
        $this->assertTrue($this->policy->update($user, $template));
    }

    /** Nur eine aktuell laufende Poolverantwortung erlaubt Änderungen an Gottesdiensten der Gemeinde. */
    public function test_only_current_poolmaster_can_update_service_in_pool_city(): void
    {
        $city = City::factory()->create();
        $service = Service::factory()->create(['city_id' => $city->id]);
        $pool = Pool::factory()->create();
        $pool->cities()->attach($city->id);

        $currentMaster = User::factory()->create();
        Poolmaster::factory()->create([
            'pool_id' => $pool->id,
            'user_id' => $currentMaster->id,
            'start' => now()->subDay()->toDateString(),
            'end' => now()->addDay()->toDateString(),
        ]);
        $expiredMaster = User::factory()->create();
        Poolmaster::factory()->create([
            'pool_id' => $pool->id,
            'user_id' => $expiredMaster->id,
            'start' => now()->subDays(5)->toDateString(),
            'end' => now()->subDays(1)->toDateString(),
        ]);

        $this->assertTrue($this->policy->update($currentMaster, $service));
        $this->assertFalse($this->policy->update($expiredMaster, $service));
    }

    /** Die Predigerübernahme prüft Rolle, offenen Zustand, Datum und Gemeindesichtbarkeit gemeinsam. */
    public function test_predicant_claim_respects_role_open_state_date_and_city_visibility(): void
    {
        $city = City::factory()->create();
        $otherCity = City::factory()->create();
        $predicant = User::factory()->create();
        $predicant->assignRole(RoleService::ROLE_PREDICANT);
        $predicant->givePermissionTo(RoleService::PERMISSION_PREDICANT_SERVICES_CLAIM);
        $predicant->cities()->attach($city->id, ['permission' => 'r']);

        $openFuture = Service::factory()->create([
            'city_id' => $city->id,
            'date' => Carbon::tomorrow(),
            'need_predicant' => true,
        ]);
        $openToday = Service::factory()->create([
            'city_id' => $city->id,
            'date' => Carbon::today(),
            'need_predicant' => true,
        ]);
        $closed = Service::factory()->create([
            'city_id' => $city->id,
            'date' => Carbon::tomorrow(),
            'need_predicant' => false,
        ]);
        $past = Service::factory()->create([
            'city_id' => $city->id,
            'date' => Carbon::yesterday(),
            'need_predicant' => true,
        ]);
        $assigned = Service::factory()->create([
            'city_id' => $city->id,
            'date' => Carbon::tomorrow(),
            'need_predicant' => true,
        ]);
        $assigned->pastors()->attach(User::factory()->create()->id, ['category' => 'P']);
        $foreign = Service::factory()->create([
            'city_id' => $otherCity->id,
            'date' => Carbon::tomorrow(),
            'need_predicant' => true,
        ]);

        $this->assertTrue($this->policy->claimPredicant($predicant, $openFuture));
        $this->assertTrue($this->policy->claimPredicant($predicant, $openToday));
        $this->assertTrue($this->policy->selfAssign($predicant, $openFuture));
        $this->assertFalse($this->policy->claimPredicant($predicant, $closed));
        $this->assertFalse($this->policy->claimPredicant($predicant, $past));
        $this->assertFalse($this->policy->claimPredicant($predicant, $assigned));
        $this->assertFalse($this->policy->claimPredicant($predicant, $foreign));

        $pastor = User::factory()->create();
        $pastor->assignRole(RoleService::ROLE_PASTOR);
        $pastor->givePermissionTo(RoleService::PERMISSION_PREDICANT_SERVICES_CLAIM);
        $pastor->cities()->attach($city->id, ['permission' => 'r']);
        $worshipEditor = User::factory()->create();
        $worshipEditor->assignRole(RoleService::ROLE_WORSHIP_EDITOR);
        $worshipEditor->givePermissionTo(RoleService::PERMISSION_PREDICANT_SERVICES_CLAIM);
        $worshipEditor->cities()->attach($city->id, ['permission' => 'r']);
        $delegated = User::factory()->create();
        $delegated->givePermissionTo(RoleService::PERMISSION_PREDICANT_SERVICES_CLAIM);
        $delegated->cities()->attach($city->id, ['permission' => 'r']);
        $regular = User::factory()->create();
        $regular->cities()->attach($city->id, ['permission' => 'r']);

        $this->assertTrue($this->policy->claimPredicant($pastor, $openFuture));
        $this->assertTrue($this->policy->claimPredicant($worshipEditor, $openFuture));
        $this->assertTrue($this->policy->claimPredicant($delegated, $openFuture));
        $this->assertFalse($this->policy->claimPredicant($regular, $openFuture));
    }
}
