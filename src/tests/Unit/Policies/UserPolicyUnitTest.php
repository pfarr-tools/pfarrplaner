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
use App\Policies\UserPolicy;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class UserPolicyUnitTest extends TestCase
{
    use RefreshDatabase;

    private UserPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new UserPolicy;
        Permission::findOrCreate('benutzer-bearbeiten', 'web');
        Permission::findOrCreate('benutzerliste-lokal-sehen', 'web');
        Permission::findOrCreate('fremden-urlaub-bearbeiten', 'web');
        Permission::findOrCreate(RoleService::PERMISSION_MAINTENANCE_PATCH, 'web');
        Permission::findOrCreate(RoleService::PERMISSION_DUPLICATE_USERS_MANAGE, 'web');
    }

    public function test_super_admin_can_index(): void
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $this->assertTrue($this->policy->index($user));
    }

    public function test_admin_can_index(): void
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_ADMIN);
        $this->assertTrue($this->policy->index($user));
    }

    public function test_regular_user_cannot_index(): void
    {
        $user = User::factory()->create();
        $this->assertFalse($this->policy->index($user));
    }

    public function test_view_returns_false_without_permission(): void
    {
        $actor = User::factory()->create();
        $subject = User::factory()->create();
        $this->assertFalse($this->policy->view($actor, $subject));
    }

    public function test_super_admin_cannot_be_updated_by_admin(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_ADMIN);
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $this->assertFalse($this->policy->update($admin, $superAdmin));
    }

    public function test_super_admin_cannot_be_deleted_by_admin(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_ADMIN);
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $this->assertFalse($this->policy->delete($admin, $superAdmin));
    }

    /** A city administrator cannot update a person whose home city is elsewhere. */
    public function test_city_administrator_cannot_update_user_from_another_city(): void
    {
        $administrator = User::factory()->create();
        $administrator->givePermissionTo('benutzer-bearbeiten');
        $administrator->cities()->attach(City::factory()->create()->getKey(), ['permission' => 'a']);

        $subject = User::factory()->create();
        $subject->homeCities()->attach(City::factory()->create()->getKey());

        $this->assertFalse($this->policy->update($administrator, $subject));
    }

    /** A city administrator may update a user associated with the administered city. */
    public function test_city_administrator_can_update_user_from_their_city(): void
    {
        $city = City::factory()->create();
        $administrator = User::factory()->create();
        $administrator->givePermissionTo('benutzer-bearbeiten');
        $administrator->cities()->attach($city->getKey(), ['permission' => 'a']);

        $subject = User::factory()->create();
        $subject->cities()->attach($city->getKey(), ['permission' => 'r']);
        $subject->homeCities()->attach($city->getKey());

        $this->assertTrue($this->policy->update($administrator, $subject));
    }

    /** A city administrator may delete a user associated with the administered city. */
    public function test_city_administrator_can_delete_user_from_their_city(): void
    {
        $city = City::factory()->create();
        $administrator = User::factory()->create();
        $administrator->givePermissionTo('benutzer-bearbeiten');
        $administrator->cities()->attach($city->getKey(), ['permission' => 'a']);

        $subject = User::factory()->create();
        $subject->cities()->attach($city->getKey(), ['permission' => 'r']);
        $subject->homeCities()->attach($city->getKey());

        $this->assertTrue($this->policy->delete($administrator, $subject));
    }

    /** A city administrator cannot delete a person whose home city is elsewhere. */
    public function test_city_administrator_cannot_delete_user_from_another_city(): void
    {
        $administrator = User::factory()->create();
        $administrator->givePermissionTo('benutzer-bearbeiten');
        $administrator->cities()->attach(City::factory()->create()->getKey(), ['permission' => 'a']);

        $subject = User::factory()->create();
        $subject->homeCities()->attach(City::factory()->create()->getKey());

        $this->assertFalse($this->policy->delete($administrator, $subject));
    }

    public function test_find_duplicates_requires_duplicate_capability(): void
    {
        $user = User::factory()->create();
        $this->assertFalse($this->policy->findDuplicates($user));
        $user->givePermissionTo(RoleService::PERMISSION_DUPLICATE_USERS_MANAGE);
        $this->assertTrue($this->policy->findDuplicates($user));
    }

    public function test_fix_duplicates_requires_duplicate_capability(): void
    {
        $user = User::factory()->create();
        $this->assertFalse($this->policy->fixDuplicates($user));
        $user->givePermissionTo(RoleService::PERMISSION_DUPLICATE_USERS_MANAGE);
        $this->assertTrue($this->policy->fixDuplicates($user));
    }

    public function test_do_join_always_returns_true(): void
    {
        $actor = User::factory()->create();
        $subject = User::factory()->create();
        $this->assertTrue($this->policy->doJoin($actor, $subject));
    }

    public function test_edit_absences_allows_self_edit(): void
    {
        $user = User::factory()->create();
        $this->assertTrue($this->policy->editAbsences($user, $user));
    }

    /** Die Aktivierung folgt Gemeinde-Verwaltung oder globaler Administratorrolle. */
    public function test_activate_in_city_requires_admin_or_city_administration(): void
    {
        $city = City::factory()->create();
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_ADMIN);
        $localAdmin = User::factory()->create();
        $localAdmin->cities()->attach($city->id, ['permission' => 'a']);
        $foreignAdmin = User::factory()->create();
        $foreignAdmin->cities()->attach(City::factory()->create()->id, ['permission' => 'a']);
        $regular = User::factory()->create();

        $this->assertTrue($this->policy->activateInCity($admin, $city));
        $this->assertTrue($this->policy->activateInCity($localAdmin, $city));
        $this->assertFalse($this->policy->activateInCity($foreignAdmin, $city));
        $this->assertFalse($this->policy->activateInCity($regular, $city));
    }

    /** Wartungspatches bleiben Administrator- und Super-Administratorkonten vorbehalten. */
    public function test_run_maintenance_patch_requires_maintenance_capability(): void
    {
        $regular = User::factory()->create();
        $delegated = User::factory()->create();
        $delegated->givePermissionTo(RoleService::PERMISSION_MAINTENANCE_PATCH);
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_ADMIN);
        $admin->givePermissionTo(RoleService::PERMISSION_MAINTENANCE_PATCH);

        $this->assertFalse($this->policy->runMaintenancePatch($regular));
        $this->assertTrue($this->policy->runMaintenancePatch($delegated));
        $this->assertTrue($this->policy->runMaintenancePatch($admin));
    }

    /** Die Wiederherstellungshistorie ist nur für andere Konten und Super-Administratoren sichtbar. */
    public function test_view_recovery_history_requires_super_admin_for_another_account(): void
    {
        $regular = User::factory()->create();
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $other = User::factory()->create();

        $this->assertFalse($this->policy->viewRecoveryHistory($regular, $other));
        $this->assertFalse($this->policy->viewRecoveryHistory($superAdmin, $superAdmin));
        $this->assertTrue($this->policy->viewRecoveryHistory($superAdmin, $other));
    }

    /** Die Rollenvergabe behält die historische Super-Admin-Ausnahme für Administrator:in bei. */
    public function test_role_management_helpers_preserve_admin_role_exception(): void
    {
        $regular = User::factory()->create();
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_ADMIN);
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $superAdminWithAdminRole = User::factory()->create();
        $superAdminWithAdminRole->assignRole([RoleService::ROLE_SUPER_ADMIN, RoleService::ROLE_ADMIN]);

        $this->assertFalse($this->policy->manageSuperAdminRole($regular));
        $this->assertFalse($this->policy->manageAdminRole($regular));
        $this->assertFalse($this->policy->manageSuperAdminRole($admin));
        $this->assertFalse($this->policy->manageAdminRole($admin));
        $this->assertTrue($this->policy->manageSuperAdminRole($superAdmin));
        $this->assertTrue($this->policy->manageAdminRole($superAdmin));
        $this->assertTrue($this->policy->manageSuperAdminRole($superAdminWithAdminRole));
        $this->assertFalse($this->policy->manageAdminRole($superAdminWithAdminRole));
    }
}
