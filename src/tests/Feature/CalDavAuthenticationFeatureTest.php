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
