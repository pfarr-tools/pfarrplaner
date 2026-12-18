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

use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Policies\ServicePolicy;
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
}
