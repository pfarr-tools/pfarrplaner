<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $
 */

namespace Tests\Feature;

use App\Http\Middleware\ForceDomain;
use App\Models\People\User;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Negative authorization coverage for privileged UserController endpoints. */
final class SecurityAdminEndpointAuthorizationFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ForceDomain::class);
    }

    /** Guests must not batch-fix duplicate user records. */
    public function test_guest_cannot_fix_duplicate_users(): void
    {
        $this->post(route('users.duplicates.fix'))
            ->assertRedirect(route('login'));
    }

    /** Guests must not finalize a user merge. */
    public function test_guest_cannot_finalize_user_join(): void
    {
        $source = User::factory()->create();
        $target = User::factory()->create();

        $this->post(route('user.join.finalize', [$source, $target]))
            ->assertRedirect(route('login'));

        self::assertDatabaseHas('users', ['id' => $source->getKey()]);
        self::assertDatabaseHas('users', ['id' => $target->getKey()]);
    }

    /** Guests must not lock another user's account. */
    public function test_guest_cannot_lock_account(): void
    {
        $target = User::factory()->create();

        $this->post(route('user.account.lock', $target))
            ->assertRedirect(route('login'));

        self::assertDatabaseHas('users', ['id' => $target->getKey(), 'is_locked' => false]);
    }

    /** Guests must not unlock a locked account. */
    public function test_guest_cannot_unlock_account(): void
    {
        $target = User::factory()->create(['is_locked' => true]);

        $this->post(route('user.account.unlock', $target))
            ->assertRedirect(route('login'));

        self::assertDatabaseHas('users', ['id' => $target->getKey(), 'is_locked' => true]);
    }

    /** A user without an administrative role must not batch-fix duplicates. */
    public function test_authenticated_user_without_admin_role_cannot_fix_duplicates(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('users.duplicates.fix'))
            ->assertForbidden();
    }

    /** A user without an administrative role must not finalize a user merge. */
    public function test_authenticated_user_without_admin_role_cannot_finalize_join(): void
    {
        $user = User::factory()->create();
        $source = User::factory()->create();
        $target = User::factory()->create();

        $this->actingAs($user)
            ->post(route('user.join.finalize', [$source, $target]))
            ->assertForbidden();

        self::assertDatabaseHas('users', ['id' => $source->getKey()]);
        self::assertDatabaseHas('users', ['id' => $target->getKey()]);
    }

    /** A regular administrator cannot run Super-Admin-only account actions. */
    public function test_regular_admin_cannot_manage_another_account_security(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_ADMIN);
        $target = User::factory()->create([
            'is_official_user' => true,
            'is_locked' => false,
            'password' => 'long-term-password',
        ]);
        $passwordHash = $target->getRawOriginal('password');

        $this->actingAs($admin)
            ->post(route('user.account.lock', $target))
            ->assertForbidden();
        $this->post(route('user.account.unlock', $target))->assertForbidden();
        $this->delete(route('user.account.reset', $target))->assertForbidden();
        $this->delete(route('user.passkeys.revoke-all', $target))->assertForbidden();

        self::assertDatabaseHas('users', [
            'id' => $target->getKey(),
            'is_official_user' => true,
            'is_locked' => false,
        ]);
        $savedTarget = $target->fresh();
        self::assertNotNull($savedTarget);
        self::assertSame($passwordHash, $savedTarget->getRawOriginal('password'));
    }

    /** A Super-Admin cannot manage the security controls of another Super-Admin. */
    public function test_super_admin_cannot_manage_another_super_admin_account_security(): void
    {
        $actor = User::factory()->create();
        $actor->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $target = User::factory()->create([
            'is_official_user' => true,
            'is_locked' => false,
            'password' => 'long-term-password',
        ]);
        $target->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $passwordHash = $target->getRawOriginal('password');

        $this->actingAs($actor)
            ->post(route('user.account.lock', $target))
            ->assertForbidden();
        $this->post(route('user.account.unlock', $target))->assertForbidden();
        $this->delete(route('user.account.reset', $target))->assertForbidden();
        $this->delete(route('user.passkeys.revoke-all', $target))->assertForbidden();

        self::assertDatabaseHas('users', [
            'id' => $target->getKey(),
            'is_official_user' => true,
            'is_locked' => false,
        ]);
        $savedTarget = $target->fresh();
        self::assertNotNull($savedTarget);
        self::assertSame($passwordHash, $savedTarget->getRawOriginal('password'));
        self::assertTrue($savedTarget->hasRole(RoleService::ROLE_SUPER_ADMIN));
    }

    /** A Super-Admin can batch-fix duplicate user records. */
    public function test_super_admin_can_fix_duplicates(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $source = User::factory()->create();
        $target = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('users.duplicates.fix'), [
                'groups' => [['target_id' => $target->getKey(), 'source_ids' => [$source->getKey()]]],
            ])
            ->assertRedirect(route('users.index'));
    }

    /** A Super-Admin can finalize a user merge. */
    public function test_super_admin_can_finalize_join(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $source = User::factory()->create();
        $target = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('user.join.finalize', [$source, $target]))
            ->assertRedirect(route('users.index'));

        self::assertDatabaseMissing('users', ['id' => $source->getKey()]);
        self::assertDatabaseHas('users', ['id' => $target->getKey()]);
    }

    /** Reguläre Benutzer dürfen keine Wartungspatches ausführen. */
    public function test_regular_user_cannot_run_maintenance_patch(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/patch/unknown')
            ->assertForbidden();
    }

    /** Administrator:innen dürfen Wartungspatches ausführen. */
    public function test_admin_can_run_maintenance_patch(): void
    {
        Permission::findOrCreate(RoleService::PERMISSION_MAINTENANCE_PATCH, 'web');
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_ADMIN);
        $admin->givePermissionTo(RoleService::PERMISSION_MAINTENANCE_PATCH);

        $this->actingAs($admin)
            ->post('/patch/unknown')
            ->assertOk();
    }
}
