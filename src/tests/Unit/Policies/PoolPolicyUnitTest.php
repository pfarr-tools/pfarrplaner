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
use App\Models\People\User;
use App\Policies\PoolPolicy;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PoolPolicyUnitTest extends TestCase
{
    use RefreshDatabase;

    private PoolPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new PoolPolicy;
        Permission::findOrCreate(RoleService::PERMISSION_LEAVE_POOLS_EDIT, 'web');
    }

    private function userWithPoolPermission(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(RoleService::PERMISSION_LEAVE_POOLS_EDIT);

        return $user;
    }

    public function test_regular_user_cannot_view_any(): void
    {
        $user = User::factory()->create();
        $this->assertFalse($this->policy->viewAny($user));
    }

    public function test_user_with_pool_permission_can_view_any(): void
    {
        $user = $this->userWithPoolPermission();
        $this->assertTrue($this->policy->viewAny($user));
    }

    public function test_pastor_role_receives_pool_permission_from_configuration(): void
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_PASTOR);
        $this->assertTrue($this->policy->viewAny($user));
    }

    public function test_admin_role_with_pool_permission_can_view_any(): void
    {
        $user = $this->userWithPoolPermission();
        $user->assignRole(RoleService::ROLE_ADMIN);
        $this->assertTrue($this->policy->viewAny($user));
    }

    public function test_regular_user_cannot_view(): void
    {
        $user = User::factory()->create();
        $pool = Pool::factory()->create();
        $this->assertFalse($this->policy->view($user, $pool));
    }

    public function test_user_with_pool_permission_can_view(): void
    {
        $user = $this->userWithPoolPermission();
        $pool = Pool::factory()->create();
        $this->assertTrue($this->policy->view($user, $pool));
    }

    public function test_regular_user_cannot_create(): void
    {
        $user = User::factory()->create();
        $this->assertFalse($this->policy->create($user));
    }

    public function test_user_with_pool_permission_can_create(): void
    {
        $user = $this->userWithPoolPermission();
        $this->assertTrue($this->policy->create($user));
    }

    public function test_regular_user_cannot_delete(): void
    {
        $user = User::factory()->create();
        $pool = Pool::factory()->create();
        $this->assertFalse($this->policy->delete($user, $pool));
    }

    public function test_user_with_pool_permission_can_delete(): void
    {
        $user = $this->userWithPoolPermission();
        $pool = Pool::factory()->create();
        $this->assertTrue($this->policy->delete($user, $pool));
    }
}
