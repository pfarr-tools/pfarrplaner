<?php

namespace Tests\Feature;

use App\Models\People\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Log;
use Laravel\Passkeys\Passkey;
use Mockery\VerificationDirector;
use Tests\TestCase;

/** Covers authenticated passkey enrollment and credential management. */
final class PasskeyManagementFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** Keep security-flow assertions independent from request-rate counters. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    /** Guests cannot start registration ceremonies. */
    public function test_guest_cannot_request_registration_options(): void
    {
        $this->getJson(route('user.passkeys.options'))->assertUnauthorized();
    }

    /** Registration options are available in any authenticated session. */
    public function test_registration_options_do_not_require_password_confirmation(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson(route('user.passkeys.options'))
            ->assertOk()
            ->assertJsonPath('options.authenticatorSelection.userVerification', 'required')
            ->assertJsonPath('options.authenticatorSelection.residentKey', 'required');

        $challenge = session('passkey.registration.challenge');
        self::assertIsArray($challenge);
        self::assertSame('registration', $challenge['purpose']);
        self::assertIsInt($challenge['expires_at']);
        self::assertIsInt($challenge['issued_at']);
        self::assertSame(60, $challenge['expires_at'] - $challenge['issued_at']);
    }

    /** Browser options permit both attachment types without weakening discoverability or verification. */
    public function test_browser_options_allow_all_authenticator_types(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        config(['passkeys.relying_party_id' => 'plan.example.test']);

        $response = $this->actingAs($user)->getJson(route('user.passkeys.options'))->assertOk();
        $options = $response->json('options');
        self::assertIsArray($options);
        $authenticatorSelection = $options['authenticatorSelection'];
        self::assertIsArray($authenticatorSelection);
        self::assertArrayNotHasKey('authenticatorAttachment', $authenticatorSelection);
        self::assertSame(true, $authenticatorSelection['requireResidentKey']);
        self::assertSame('required', $authenticatorSelection['residentKey']);
        self::assertSame('required', $authenticatorSelection['userVerification']);
        self::assertSame('none', $options['attestation']);
        $publicKeyCredentialParameters = $options['pubKeyCredParams'];
        self::assertIsArray($publicKeyCredentialParameters);
        self::assertSame([-7, -257], array_column($publicKeyCredentialParameters, 'alg'));
        $relyingParty = $options['rp'];
        self::assertIsArray($relyingParty);
        self::assertSame('plan.example.test', $relyingParty['id']);
        self::assertEmpty($options['extensions'] ?? []);
    }

    /** Deleted credentials disappear and every retry replaces the previous challenge. */
    public function test_registration_retry_reloads_credentials_and_challenge(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $key = $this->createPasskey($user, 'Old key');
        $key->update(['credential_id' => 'Zml4dHVyZQ']);

        $first = $this->actingAs($user)->getJson(route('user.passkeys.options'))->assertOk();
        $excludedCredentials = $first->json('options.excludeCredentials');
        self::assertIsArray($excludedCredentials);
        self::assertCount(1, $excludedCredentials);

        $user->passkeys()->delete();
        $second = $this->getJson(route('user.passkeys.options'))->assertOk();
        self::assertSame([], $second->json('options.excludeCredentials'));
        self::assertNotSame($first->json('options.challenge'), $second->json('options.challenge'));

        $this->postJson(route('user.passkeys.store'), [])->assertUnprocessable();
        self::assertNull(session('passkey.registration_options'));
        self::assertNull(session('passkey.registration.challenge'));

        $this->getJson(route('user.passkeys.options'))->assertOk();
        $this->travel(61)->seconds();
        $this->postJson(route('user.passkeys.store'), [])->assertUnprocessable();
        self::assertNull(session('passkey.registration_options'));
    }

    /** Diagnosis accepts only bounded categories and never logs extra client data. */
    public function test_registration_diagnostics_exclude_secrets(): void
    {
        $log = Log::spy();
        /** @var User $user */
        $user = User::factory()->create();
        $diagnosis = [
            'correlation_id' => 'a72667da-6eef-4e78-a0dd-d3810230a840',
            'phase' => 'authenticator',
            'error' => 'NotAllowedError',
            'browser' => 'Chrome',
            'platform' => 'Android',
            'status' => null,
        ];

        $this->postJson(route('user.passkeys.diagnostics'), $diagnosis)->assertUnauthorized();
        $this->actingAs($user)->postJson(route('user.passkeys.diagnostics'), $diagnosis + [
            'message' => 'SECRET',
            'credential' => ['id' => 'SECRET'],
        ])->assertNoContent();
        /** @var VerificationDirector $noticeVerification */
        $noticeVerification = $log->shouldHaveReceived('notice');
        $noticeVerification->once()->with('Passkey registration client failure', $diagnosis);

        $this->postJson(route('user.passkeys.diagnostics'), array_replace($diagnosis, [
            'error' => 'SECRET',
        ]))->assertUnprocessable();
    }

    /** Validation failures carry the same bounded ID as their server log entry. */
    public function test_registration_failure_has_server_correlation(): void
    {
        $log = Log::spy();
        /** @var User $user */
        $user = User::factory()->create();
        $id = 'a72667da-6eef-4e78-a0dd-d3810230a840';

        $this->actingAs($user)->getJson(route('user.passkeys.options'))->assertOk();
        $this->postJson(route('user.passkeys.store'), [], ['X-Passkey-Request-ID' => $id])
            ->assertUnprocessable()->assertHeader('X-Passkey-Request-ID', $id);
        /** @var VerificationDirector $warningVerification */
        $warningVerification = $log->shouldHaveReceived('warning');
        $warningVerification->once()->with('Passkey registration server failure', [
            'correlation_id' => $id,
            'phase' => 'store',
            'status' => 422,
        ]);
    }

    /** An impersonated administrator cannot enroll a credential for the target user. */
    public function test_impersonated_session_cannot_manage_passkeys(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $passkey = $this->createPasskey($user, 'Existing key');

        $this->actingAs($user)
            ->withSession(['adminUserSwitchBack' => 9001])
            ->getJson(route('user.passkeys.options'))
            ->assertForbidden();

        $this->actingAs($user)
            ->withSession(['adminUserSwitchBack' => 9001])
            ->deleteJson(route('user.passkeys.destroy', $passkey))
            ->assertForbidden();

        self::assertDatabaseHas('passkeys', ['id' => $passkey->getKey()]);
    }

    /** Credential lists never return stored public key or credential data. */
    public function test_passkey_list_returns_only_safe_management_fields(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $passkey = $this->createPasskey($user, 'Office key');

        $response = $this->actingAs($user)
            ->getJson(route('user.passkeys.index'))
            ->assertOk()
            ->assertJsonPath('passkeys.0.name', 'Office key');

        self::assertSame($passkey->getKey(), $response->json('passkeys.0.id'));
        $listedPasskey = $response->json('passkeys.0');
        self::assertIsArray($listedPasskey);
        self::assertArrayNotHasKey('credential', $listedPasskey);
        self::assertArrayNotHasKey('credential_id', $listedPasskey);
    }

    /** An authenticated user may rename their own passkey. */
    public function test_user_can_rename_own_passkey_without_password_confirmation(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $passkey = $this->createPasskey($user, 'Old name');

        $this->actingAs($user)
            ->patchJson(route('user.passkeys.rename', $passkey), ['name' => 'New name'])
            ->assertOk()
            ->assertJsonPath('name', 'New name');

        $refreshed = $passkey->fresh();
        self::assertNotNull($refreshed);
        self::assertSame('New name', $refreshed->name);
    }

    /** An account cannot register a second passkey using an existing display name. */
    public function test_user_cannot_register_passkey_with_duplicate_name(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->createPasskey($user, 'Arbeitslaptop');
        $this->actingAs($user)->getJson(route('user.passkeys.options'))->assertOk();

        $this->postJson(route('user.passkeys.store'), [
            'name' => '  arbeitslaptop  ',
            'credential' => $this->registrationCredential(),
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'passkey_name_taken')
            ->assertJsonPath(
                'errors.name.0',
                'Dieser Gerätename wird bereits für einen Passkey verwendet. Bitte wähle einen anderen Namen.',
            );

        self::assertSame(1, $user->passkeys()->count());
    }

    /** Renaming to a name already used by another credential is rejected and keeps the old name. */
    public function test_user_cannot_rename_passkey_to_duplicate_name(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $first = $this->createPasskey($user, 'Office key');
        $second = $this->createPasskey($user, 'Private key');

        $this->actingAs($user)
            ->patchJson(route('user.passkeys.rename', $second), ['name' => '  OFFICE KEY '])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'passkey_name_taken');

        self::assertSame('Private key', $second->fresh()?->name);
        self::assertSame('Office key', $first->fresh()?->name);
    }

    /** A passkey may keep its own name, and names are independent between accounts. */
    public function test_passkey_names_are_unique_per_account_only(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        /** @var User $other */
        $other = User::factory()->create();
        $own = $this->createPasskey($user, 'Laptop');
        $foreign = $this->createPasskey($other, 'Laptop');

        $this->actingAs($user)
            ->patchJson(route('user.passkeys.rename', $own), ['name' => 'Laptop'])
            ->assertOk()
            ->assertJsonPath('name', 'Laptop');

        $this->actingAs($other)
            ->patchJson(route('user.passkeys.rename', $foreign), ['name' => 'Laptop'])
            ->assertOk()
            ->assertJsonPath('name', 'Laptop');
    }

    /** The database itself rejects duplicate names even without application validation. */
    public function test_database_enforces_unique_names_per_account(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->createPasskey($user, 'Tablet');

        $this->expectException(QueryException::class);

        $this->createPasskey($user, 'Tablet');
    }

    /** A user cannot rename or revoke credentials belonging to another account. */
    public function test_user_cannot_manage_another_accounts_passkey(): void
    {
        /** @var User $owner */
        $owner = User::factory()->create();
        /** @var User $attacker */
        $attacker = User::factory()->create();
        $passkey = $this->createPasskey($owner, 'Private key');

        $this->actingAs($attacker)
            ->patchJson(route('user.passkeys.rename', $passkey), ['name' => 'Stolen'])
            ->assertNotFound();

        $refreshed = $passkey->fresh();
        self::assertNotNull($refreshed);
        self::assertSame('Private key', $refreshed->name);
        self::assertDatabaseHas('passkeys', ['id' => $passkey->getKey()]);
    }

    /** An authenticated owner can revoke their own passkey. */
    public function test_user_can_revoke_own_passkey_without_password_confirmation(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $passkey = $this->createPasskey($user, 'Retired key');

        $this->actingAs($user)
            ->deleteJson(route('user.passkeys.destroy', $passkey))
            ->assertNoContent();

        self::assertDatabaseMissing('passkeys', ['id' => $passkey->getKey()]);
    }

    /**
     * Build a syntactically valid authenticator response for registration tests.
     *
     * @return array<string, mixed> Browser-shaped credential without key material.
     */
    private function registrationCredential(): array
    {
        return [
            'id' => 'Y3JlZGVudGlhbC1ieXRlcw',
            'rawId' => 'Y3JlZGVudGlhbC1ieXRlcw==',
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => 'eyJ0eXBlIjoid2ViYXV0aG4uY3JlYXRlIiwiY2hhbGxlbmdlIjoiQUFBQSIsIm9yaWdpbiI6Imh0dHBzOlwvXC9leGFtcGxlLnRlc3QiLCJjcm9zc09yaWdpbiI6ZmFsc2V9',
                'attestationObject' => 'o2NmbXRkbm9uZWdhdHRTdG10gGhhdXRoRGF0YVglAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAFAAAAAA==',
                'transports' => [],
            ],
        ];
    }

    /** Create a credential fixture without storing real authenticator secrets. */
    private function createPasskey(User $user, string $name): Passkey
    {
        return $user->passkeys()->create([
            'name' => $name,
            'credential_id' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
            'credential' => ['publicKey' => 'fixture-only'],
        ]);
    }
}
