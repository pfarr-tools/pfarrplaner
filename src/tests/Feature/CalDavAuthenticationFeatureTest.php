<?php

namespace Tests\Feature;

use App\Models\People\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** Verify CalDAV accepts dedicated API tokens but never account passwords. */
final class CalDavAuthenticationFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** The DAV endpoint rejects legacy account passwords at the HTTP boundary. */
    public function test_dav_http_basic_rejects_legacy_account_passwords(): void
    {
        $user = User::factory()->create([
            'email' => 'calendar@example.test',
            'is_official_user' => true,
            'password' => 'legacy-password',
        ]);
        DB::table('calendar_connections')->insert([
            'user_id' => $user->getKey(),
            'title' => 'Kalender',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->davOptions((string) $user->email, 'legacy-password')
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate');
    }

    /** A calendar user's dedicated token authenticates while their old password does not. */
    public function test_caldav_uses_api_tokens_instead_of_passwords(): void
    {
        $token = 'dav-api-token-with-sufficient-entropy';
        $user = User::factory()->create([
            'email' => 'calendar@example.test',
            'is_official_user' => true,
            'password' => 'legacy-password',
            'api_token' => hash('sha256', $token),
        ]);
        DB::table('calendar_connections')->insert([
            'user_id' => $user->getKey(),
            'title' => 'Kalender',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->davOptions((string) $user->email, $token)->assertOk();
        self::assertAuthenticatedAs($user);
    }

    /** A Sanctum personal access token can authenticate CalDAV for its owner. */
    public function test_caldav_accepts_sanctum_personal_access_tokens(): void
    {
        $user = User::factory()->create([
            'email' => 'calendar@example.test',
            'is_official_user' => true,
        ]);
        DB::table('calendar_connections')->insert([
            'user_id' => $user->getKey(),
            'title' => 'Kalender',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $token = $user->createToken('CalDAV')->plainTextToken;

        $this->davOptions((string) $user->email, $token)->assertOk();
        self::assertAuthenticatedAs($user);
    }

    /** A web account lock does not change the dedicated DAV credential. */
    public function test_caldav_login_remains_available_when_web_account_is_locked(): void
    {
        $token = 'dav-token-remains-valid-while-web-locked';
        $user = User::factory()->create([
            'email' => 'calendar@example.test',
            'is_official_user' => true,
            'is_locked' => true,
            'api_token' => hash('sha256', $token),
        ]);
        DB::table('calendar_connections')->insert([
            'user_id' => $user->getKey(),
            'title' => 'Kalender',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->davOptions((string) $user->email, $token)->assertOk();
    }

    /** Calendar-feed-only tokens cannot be used as CalDAV account credentials. */
    public function test_caldav_rejects_calendar_feed_tokens(): void
    {
        $user = $this->calendarUser('feed-token@example.test');
        $feedToken = $user->createToken('Kalender-Feed', ['calendar:feed'])->plainTextToken;

        $response = $this->davOptions((string) $user->email, $feedToken);
        $response->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Basic realm="Pfarrplaner DAV"');
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    /** Non-official accounts, removed accounts, and accounts without calendar connections are rejected. */
    public function test_caldav_rejects_inactive_and_unconnected_accounts(): void
    {
        $nonOfficial = $this->calendarUser('non-official@example.test');
        $nonOfficial->forceFill(['is_official_user' => false])->save();
        $nonOfficialToken = $nonOfficial->createToken('CalDAV')->plainTextToken;
        $this->davOptions('non-official@example.test', $nonOfficialToken)->assertUnauthorized();

        $unconnected = User::factory()->createOne([
            'email' => 'unconnected@example.test',
            'is_official_user' => true,
        ]);
        $unconnectedToken = $unconnected->createToken('CalDAV')->plainTextToken;
        $this->davOptions('unconnected@example.test', $unconnectedToken)->assertUnauthorized();

        $deleted = $this->calendarUser('deleted@example.test');
        $deletedToken = $deleted->createToken('CalDAV')->plainTextToken;
        $deleted->delete();
        $this->davOptions('deleted@example.test', $deletedToken)->assertUnauthorized();
    }

    /** A valid token only authenticates the matching e-mail owner and is revoked immediately. */
    public function test_caldav_rejects_foreign_and_revoked_tokens(): void
    {
        $owner = $this->calendarUser('owner-auth@example.test');
        $other = $this->calendarUser('other-auth@example.test');
        $otherToken = $other->createToken('CalDAV')->plainTextToken;
        $this->davOptions('owner-auth@example.test', $otherToken)->assertUnauthorized();

        $ownerToken = $owner->createToken('CalDAV')->plainTextToken;
        $this->davOptions('owner-auth@example.test', $ownerToken)->assertOk();
        $owner->tokens()->delete();
        $this->davOptions('owner-auth@example.test', $ownerToken)->assertUnauthorized();
    }

    /** Repeated failed logins return a rate-limit response without session cookies. */
    public function test_caldav_rate_limit_response_is_stateless_and_has_retry_after(): void
    {
        $this->calendarUser('limited@example.test');
        config(['caldav.auth_rate_limit' => 1]);
        $this->davOptions('limited@example.test', 'wrong')->assertUnauthorized();
        $limited = $this->davOptions('limited@example.test', 'wrong');
        $limited->assertStatus(429);
        self::assertGreaterThan(0, (int) $limited->headers->get('Retry-After'));
        self::assertStringContainsString('no-store', (string) $limited->headers->get('Cache-Control'));
        self::assertSame([], $limited->headers->getCookies());
    }

    /**
     * Erstellt ein Kalenderkonto mit Verbindung.
     */
    private function calendarUser(string $email): User
    {
        $user = User::factory()->createOne([
            'email' => $email,
            'is_official_user' => true,
        ]);
        DB::table('calendar_connections')->insert([
            'user_id' => $user->getKey(),
            'title' => 'Kalender',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    /**
     * Sendet eine optionale DAV-Anfrage mit Basic-Zugangsdaten.
     *
     * @return TestResponse<Response> Antwort.
     */
    private function davOptions(string $email, string $password): TestResponse
    {
        return $this->withServerVariables([
            'PHP_AUTH_USER' => $email,
            'PHP_AUTH_PW' => $password,
        ])->call('OPTIONS', '/dav/');
    }
}
