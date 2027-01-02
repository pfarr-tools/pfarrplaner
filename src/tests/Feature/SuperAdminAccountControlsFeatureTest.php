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

use App\Jobs\ProcessPasswordlessLoginLinkRequest;
use App\Models\People\User;
use App\Services\RoleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use RoundlyConsulting\TwoFactor\Contracts\TwoFactorService;
use Tests\Support\GraphqlApiTestHelpers;
use Tests\TestCase;

/** Covers privileged account controls available to Super-Administrators. */
final class SuperAdminAccountControlsFeatureTest extends TestCase
{
    use GraphqlApiTestHelpers;

    /** A Super-Admin can lock and unlock another user's web account. */
    public function test_super_admin_can_lock_and_unlock_another_account(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $target = User::factory()->create(['is_official_user' => true]);

        $this->actingAs($admin)
            ->post('/admin/benutzer/'.$target->id.'/konto/sperren')
            ->assertRedirect(route('user.edit', $target));

        self::assertDatabaseHas('users', [
            'id' => $target->getKey(),
            'is_locked' => true,
        ]);

        $this->actingAs($admin)
            ->post('/admin/benutzer/'.$target->id.'/konto/entsperren')
            ->assertRedirect(route('user.edit', $target));

        self::assertDatabaseHas('users', [
            'id' => $target->getKey(),
            'is_locked' => false,
        ]);
    }

    /** Sperren widerruft GraphQL-, OAuth- und Download-Zugangsdaten und erhält DAV-Wildcard-/Legacy-Tokens. */
    public function test_locking_account_revokes_graphql_oauth_and_download_but_preserves_dav_tokens(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $target = User::factory()->create([
            'is_official_user' => true,
            'is_locked' => false,
            'email' => 'locked-dav@example.test',
        ]);
        DB::table('calendar_connections')->insert([
            'user_id' => $target->getKey(),
            'title' => 'Kalender',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $fixture = $this->oauthFixtureForUser($target, 'lock');
        $wildcard = $target->createToken('DAV-Wildcard', ['*']);
        $wildcardId = $wildcard->accessToken->getKey();
        $wildcardToken = $wildcard->plainTextToken;
        $legacyToken = 'legacy-dav-token-while-locked';
        $target->forceFill(['api_token' => hash('sha256', $legacyToken)])->save();
        $this->graphqlRequest($fixture['raw_access'], '{ apiVersion }')->assertOk();

        $this->actingAs($admin)
            ->post('/admin/benutzer/'.$target->id.'/konto/sperren')
            ->assertRedirect(route('user.edit', $target));

        $client = $fixture['client'];
        $freshClient = $client->refresh();
        self::assertFalse((bool) $freshClient->active);
        self::assertNotNull($freshClient->revoked_at);
        foreach (['access', 'refresh', 'code', 'grant', 'personal_grant'] as $key) {
            $model = $fixture[$key];
            self::assertNotNull($model->refresh()->revoked_at, $key.' wurde nicht widerrufen.');
        }
        self::assertDatabaseMissing('personal_access_tokens', ['id' => $fixture['personal_id']]);
        self::assertDatabaseHas('personal_access_tokens', ['id' => $wildcardId]);
        self::assertSame(hash('sha256', $legacyToken), $target->fresh()?->api_token);
        $this->graphqlRequest($fixture['raw_access'], '{ apiVersion }')->assertStatus(401);

        $this->flushHeaders();
        $this->withServerVariables([
            'PHP_AUTH_USER' => 'locked-dav@example.test',
            'PHP_AUTH_PW' => $wildcardToken,
        ])->call('OPTIONS', '/dav/')->assertOk();
        $this->flushHeaders();
        $this->withServerVariables([
            'PHP_AUTH_USER' => 'locked-dav@example.test',
            'PHP_AUTH_PW' => $legacyToken,
        ])->call('OPTIONS', '/dav/')->assertOk();

        $this->actingAs($admin)
            ->post('/admin/benutzer/'.$target->id.'/konto/entsperren')
            ->assertRedirect(route('user.edit', $target));
        self::assertFalse((bool) $client->refresh()->active);
        $this->graphqlRequest($fixture['raw_access'], '{ apiVersion }')->assertStatus(401);
    }

    /** Ordinary administrators cannot invoke Super-Admin account controls. */
    public function test_non_super_admin_cannot_lock_another_account(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_ADMIN);
        $target = User::factory()->create(['is_official_user' => true]);

        $this->actingAs($admin)
            ->post('/admin/benutzer/'.$target->id.'/konto/sperren')
            ->assertForbidden();

        $freshTarget = $target->fresh();
        self::assertNotNull($freshTarget);
        self::assertFalse($freshTarget->isLocked);
    }

    /** Super-Admins cannot change their own account or another Super-Admin. */
    public function test_super_admin_cannot_lock_self_or_another_super_admin(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $otherSuperAdmin = User::factory()->create(['is_official_user' => true]);
        $otherSuperAdmin->assignRole(RoleService::ROLE_SUPER_ADMIN);

        $this->actingAs($admin)
            ->post('/admin/benutzer/'.$admin->id.'/konto/sperren')
            ->assertForbidden();
        $this->actingAs($admin)
            ->post('/admin/benutzer/'.$otherSuperAdmin->id.'/konto/sperren')
            ->assertForbidden();

        $freshAdmin = $admin->fresh();
        $freshOtherAdmin = $otherSuperAdmin->fresh();
        self::assertNotNull($freshAdmin);
        self::assertNotNull($freshOtherAdmin);
        self::assertFalse($freshAdmin->isLocked);
        self::assertFalse($freshOtherAdmin->isLocked);
    }

    /** Locked accounts cannot receive new passwordless web login links. */
    public function test_locked_accounts_do_not_receive_email_login_links(): void
    {
        Mail::fake();
        $user = User::factory()->create(['is_official_user' => true]);
        $user->forceFill(['is_locked' => true])->save();

        (new ProcessPasswordlessLoginLinkRequest((string) $user->email))->handle();

        Mail::assertNothingQueued();
        self::assertDatabaseCount('passwordless_login_links', 0);
    }

    /** A locked user's existing web session is rejected on the next protected request. */
    public function test_locked_account_cannot_continue_using_an_existing_web_session(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $target = User::factory()->create(['is_official_user' => true]);

        $this->actingAs($admin)
            ->post('/admin/benutzer/'.$target->id.'/konto/sperren')
            ->assertRedirect(route('user.edit', $target));
        $freshTarget = $target->fresh();
        self::assertNotNull($freshTarget);
        self::assertTrue($freshTarget->isLocked);

        $this->actingAs($target)
            ->get('/profil')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    /** A login link issued before account lock cannot authenticate the locked user. */
    public function test_locked_account_cannot_redeem_an_existing_email_login_link(): void
    {
        $user = User::factory()->create(['is_official_user' => true]);
        $user->forceFill(['is_locked' => true])->save();
        $linkId = DB::table('passwordless_login_links')->insertGetId([
            'user_id' => $user->getKey(),
            'token_hash' => hash('sha256', 'link-issued-before-lock'),
            'expires_at' => now()->addMinutes(5),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withSession(['login.link.confirmation_id' => $linkId])
            ->from(route('login.link.confirm-form'))
            ->post(route('login.link.confirm'));

        $this->assertGuest();
        self::assertNotNull(DB::table('passwordless_login_links')->where('id', $linkId)->value('consumed_at'));
    }

    /** A Super-Admin can remove only account data while preserving the person record. */
    public function test_super_admin_can_reset_account_to_person_without_login(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $target = User::factory()->create([
            'email' => 'person@example.test',
            'is_official_user' => true,
            'api_token' => 'calendar-token',
            'remember_token' => 'remember-before-reset',
        ]);
        $setup = $target->startTwoFactorEnrolment();
        $target->confirmTwoFactor(app(TwoFactorService::class)->currentCode($setup->secret));
        $target->passkeys()->create([
            'name' => 'Arbeitslaptop',
            'credential_id' => 'credential-before-reset',
            'credential' => ['publicKey' => 'fixture-only'],
        ]);
        $target->createToken('calendar-client');
        $fixture = $this->oauthFixtureForUser($target, 'reset');
        $linkId = DB::table('passwordless_login_links')->insertGetId([
            'user_id' => $target->getKey(),
            'token_hash' => hash('sha256', 'link-before-reset'),
            'expires_at' => now()->addMinutes(5),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $challengeId = DB::table('two_factor_login_challenges')->insertGetId([
            'user_id' => $target->getKey(),
            'code_hash' => Hash::make('12345678'),
            'expires_at' => now()->addMinutes(5),
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->delete('/admin/benutzer/'.$target->id.'/konto')
            ->assertRedirect(route('user.edit', $target));

        $target->refresh();
        self::assertSame('person@example.test', $target->email);
        self::assertFalse($target->isOfficialUser);
        self::assertNull($target->password);
        self::assertNull($target->api_token);
        $this->withServerVariables([
            'PHP_AUTH_USER' => 'person@example.test',
            'PHP_AUTH_PW' => 'calendar-token',
        ])->call('OPTIONS', '/dav/')->assertUnauthorized();
        self::assertNotSame('remember-before-reset', $target->remember_token);
        self::assertNull($target->getAttribute('two_factor_secret'));
        self::assertNull($target->getAttribute('two_factor_recovery_codes'));
        self::assertDatabaseCount('passkeys', 0);
        self::assertDatabaseCount('personal_access_tokens', 0);
        self::assertNotNull(DB::table('passwordless_login_links')->where('id', $linkId)->value('consumed_at'));
        self::assertNotNull(DB::table('two_factor_login_challenges')->where('id', $challengeId)->value('consumed_at'));
        $client = $fixture['client'];
        self::assertFalse((bool) $client->refresh()->active);
        self::assertNotNull($client->revoked_at);
        foreach (['access', 'refresh', 'code', 'grant', 'personal_grant'] as $key) {
            $model = $fixture[$key];
            self::assertNotNull($model->refresh()->revoked_at, $key.' wurde nicht widerrufen.');
        }
        $this->graphqlRequest($fixture['raw_access'], '{ apiVersion }')->assertStatus(401);
    }

    /** Das Löschen eines Kontos widerruft persönliche Clients und Downloadfreigaben. */
    public function test_deleting_user_revokes_clients_and_download_grants(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $target = User::factory()->create(['is_official_user' => true]);
        $fixture = $this->oauthFixtureForUser($target, 'delete');
        $client = $fixture['client'];
        $grant = $fixture['grant'];
        $personalGrant = $fixture['personal_grant'];

        $this->actingAs($admin)
            ->delete(route('user.destroy', $target))
            ->assertRedirect(route('users.index'));

        self::assertDatabaseMissing('users', ['id' => $target->getKey()]);
        self::assertFalse((bool) $client->refresh()->active);
        self::assertNotNull($client->revoked_at);
        self::assertNotNull($grant->refresh()->revoked_at);
        self::assertNotNull($personalGrant->refresh()->revoked_at);
        self::assertDatabaseMissing('personal_access_tokens', ['id' => $fixture['personal_id']]);
        $this->graphqlRequest($fixture['raw_access'], '{ apiVersion }')->assertStatus(401);
    }

    /** A Super-Admin can invalidate all passkeys belonging to another account. */
    public function test_super_admin_can_revoke_all_target_passkeys(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $target = User::factory()->create(['is_official_user' => true]);
        foreach (['Arbeitslaptop', 'Mobiltelefon'] as $name) {
            $target->passkeys()->create([
                'name' => $name,
                'credential_id' => 'credential-'.$name,
                'credential' => ['publicKey' => 'fixture-only'],
            ]);
        }

        $this->actingAs($admin)
            ->delete('/admin/benutzer/'.$target->id.'/passkeys')
            ->assertRedirect(route('user.edit', $target));

        self::assertDatabaseCount('passkeys', 0);
    }

    /** A Super-Admin sees safe passkey metadata in the account editor. */
    public function test_super_admin_can_view_target_passkeys_in_user_editor(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $target = User::factory()->create(['is_official_user' => true]);
        $passkey = $target->passkeys()->create([
            'name' => 'Arbeitslaptop',
            'credential_id' => 'credential-view-target',
            'credential' => ['publicKey' => 'must-not-be-returned'],
        ]);

        $this->actingAs($admin)
            ->get(route('user.edit', $target))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/User/UserEditor')
                ->has('passkeys', 1)
                ->where('passkeys.0.id', $passkey->getKey())
                ->where('passkeys.0.name', 'Arbeitslaptop')
                ->missing('passkeys.0.credential')
                ->missing('passkeys.0.credential_id'));
    }

    /** A Super-Admin may rename or revoke one passkey on a target account. */
    public function test_super_admin_can_rename_and_revoke_one_target_passkey(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $target = User::factory()->create(['is_official_user' => true]);
        $passkey = $target->passkeys()->create([
            'name' => 'Alter Name',
            'credential_id' => 'credential-manage-target',
            'credential' => ['publicKey' => 'fixture-only'],
        ]);

        $this->actingAs($admin)
            ->patch(route('user.passkeys.rename-target', [$target, $passkey]), ['name' => 'Neuer Name'])
            ->assertRedirect(route('user.edit', $target));

        self::assertDatabaseHas('passkeys', ['id' => $passkey->getKey(), 'name' => 'Neuer Name']);

        $this->actingAs($admin)
            ->delete(route('user.passkeys.destroy-target', [$target, $passkey]))
            ->assertRedirect(route('user.edit', $target));

        self::assertDatabaseMissing('passkeys', ['id' => $passkey->getKey()]);
    }

    /** Ordinary admins and mismatched passkey targets cannot manage target passkeys. */
    public function test_only_authorized_super_admin_can_manage_target_passkeys(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_ADMIN);
        $target = User::factory()->create(['is_official_user' => true]);
        $other = User::factory()->create(['is_official_user' => true]);
        $passkey = $target->passkeys()->create([
            'name' => 'Arbeitslaptop',
            'credential_id' => 'credential-denied-target',
            'credential' => ['publicKey' => 'fixture-only'],
        ]);

        $this->actingAs($admin)
            ->patch(route('user.passkeys.rename-target', [$target, $passkey]), ['name' => 'Fremd'])
            ->assertForbidden();

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $this->actingAs($superAdmin)
            ->delete(route('user.passkeys.destroy-target', [$other, $passkey]))
            ->assertNotFound();

        self::assertDatabaseHas('passkeys', ['id' => $passkey->getKey(), 'name' => 'Arbeitslaptop']);
    }

    /** A target locked during the TOTP step cannot finish its pending web login. */
    public function test_locked_account_cannot_complete_an_existing_two_factor_challenge(): void
    {
        $user = User::factory()->create(['is_official_user' => true]);
        $setup = $user->startTwoFactorEnrolment();
        $user->confirmTwoFactor(app(TwoFactorService::class)->currentCode($setup->secret));
        $this->travel(31)->seconds();
        $user->forceFill(['is_locked' => true])->save();
        $this->withSession(['login.challenge' => [
            'user_id' => $user->getKey(),
            'remember' => false,
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]]);

        $this->post(route('login.challenge.verify'), [
            'code' => app(TwoFactorService::class)->currentCode($setup->secret),
        ])->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
