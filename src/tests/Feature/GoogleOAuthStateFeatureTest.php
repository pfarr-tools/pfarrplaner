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

use App\Models\People\User;
use App\Models\Places\City;
use Google_Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Session;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

/**
 * Google-Client, der den Code-Austausch ohne Netzwerkzugriff protokolliert.
 */
final class RecordingGoogleClient extends Google_Client
{
    /** @var array{0?: string, 1?: string|null} Code und PKCE-Verifier des Austauschs. */
    public private(set) array $codeExchange = [];

    /**
     * Protokolliere den Austausch und liefere ein deterministisches Tokenpaar.
     *
     * @param  mixed  $code  Autorisierungscode aus dem Callback.
     * @param  mixed  $codeVerifier  PKCE-Verifier aus der Sitzung.
     * @return array<string, string> Simulierte Tokenantwort.
     */
    public function fetchAccessTokenWithAuthCode($code, $codeVerifier = null)
    {
        Assert::assertIsString($code);
        $this->codeExchange = [$code, is_string($codeVerifier) ? $codeVerifier : null];
        $token = ['access_token' => 'oauth-access-token-278', 'refresh_token' => 'oauth-refresh-token-278'];
        $this->setAccessToken($token);

        return $token;
    }
}

/**
 * Google-Client, der einen Code-Austausch ohne neues Refresh-Token simuliert.
 */
final class NoRefreshTokenGoogleClient extends Google_Client
{
    /**
     * Liefere nur ein Access-Token, ohne neues Refresh-Token.
     *
     * @param  mixed  $code  Autorisierungscode aus dem Callback.
     * @param  mixed  $codeVerifier  PKCE-Verifier aus der Sitzung.
     * @return array<string, string> Simulierte Tokenantwort ohne Refresh-Token.
     */
    public function fetchAccessTokenWithAuthCode($code, $codeVerifier = null)
    {
        $token = ['access_token' => 'oauth-access-only-278'];
        $this->setAccessToken($token);

        return $token;
    }
}

/** Prüft State-Bindung, Ablauf und PKCE des Google-OAuth-Callbacks. */
final class GoogleOAuthStateFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** Sitzungsschlüssel des Controller-Rests. */
    private const SESSION_KEY = 'google.oauth.pending';

    /**
     * Aktiviere die Google-Integration und verwende eine feste Anwendungs-URL.
     */
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'google.client_id' => 'client-id-278',
            'google.client_secret' => 'client-secret-278',
            'app.url' => 'http://localhost',
        ]);
    }

    /** Der Start erzeugt einen unvorhersehbaren State und einen S256-Code-Challenge. */
    public function test_start_creates_unpredictable_state_and_pkce_challenge(): void
    {
        $user = User::factory()->create();
        $city = $this->createCityWithoutGoogleTokens();
        $this->actingAs($user);

        $first = $this->get(route('google-auth', ['city' => $city->id, 'nextStep' => '/erster-schritt']));
        $first->assertRedirect();
        $firstQuery = $this->authorizationQuery($first->headers->get('Location'));

        $second = $this->get(route('google-auth', ['city' => $city->id]));
        $second->assertRedirect();
        $secondQuery = $this->authorizationQuery($second->headers->get('Location'));

        $state = $firstQuery['state'] ?? null;
        self::assertIsString($state);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $state);
        self::assertNotSame($state, $secondQuery['state'] ?? null);
        self::assertSame('S256', $firstQuery['code_challenge_method'] ?? null);
        self::assertSame('consent', $firstQuery['prompt'] ?? null);

        // Die Gemeinde-ID gehört in die serverseitige Sitzung, nicht in den State.
        // Ein 64-stelliger Hex-Zufallswert kann die Ziffer der ID zufällig
        // enthalten; die Bindung wird daher an der Sitzung statt per Teilstring
        // im State geprüft.
        $pending = Session::get(self::SESSION_KEY);
        self::assertIsArray($pending);
        self::assertSame($city->id, $pending['city_id'] ?? null);
        self::assertSame($secondQuery['state'] ?? null, $pending['state'] ?? null);

        $challenge = $firstQuery['code_challenge'] ?? null;
        self::assertIsString($challenge);
        self::assertNotSame('', $challenge);
    }

    /** Ein gültiger State führt zum Code-Austausch mit dem gespeicherten PKCE-Verifier und wird verbraucht. */
    public function test_valid_state_exchanges_code_with_pkce_and_cannot_be_replayed(): void
    {
        $user = User::factory()->create();
        $city = $this->createCityWithoutGoogleTokens();
        $client = new RecordingGoogleClient;
        $this->app->instance(Google_Client::class, $client);
        $this->actingAs($user);

        $start = $this->get(route('google-auth', ['city' => $city->id, 'nextStep' => '/ziel']));
        $start->assertRedirect();
        $query = $this->authorizationQuery($start->headers->get('Location'));
        $state = $query['state'] ?? null;
        self::assertIsString($state);
        $challenge = $query['code_challenge'] ?? null;
        self::assertIsString($challenge);

        $callback = $this->get(route('google-auth', [
            'state' => $state,
            'code' => 'auth-code-278',
        ]));
        $callback->assertRedirect('http://localhost/ziel');

        self::assertSame('auth-code-278', $client->codeExchange[0] ?? null);
        $verifier = $client->codeExchange[1] ?? null;
        self::assertIsString($verifier);
        self::assertSame(
            $challenge,
            rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=')
        );

        $updatedCity = $city->fresh();
        self::assertNotNull($updatedCity);
        self::assertSame('oauth-access-token-278', $updatedCity->google_access_token);
        self::assertSame('oauth-refresh-token-278', $updatedCity->google_refresh_token);
        self::assertNull(Session::get(self::SESSION_KEY));

        $this->get(route('google-auth', ['state' => $state, 'code' => 'auth-code-278']))
            ->assertBadRequest();
    }

    /** Ein Callback ohne neues Refresh-Token leert die gespeicherten Google-Token und meldet einen Fehler. */
    public function test_callback_without_refresh_token_clears_google_credentials(): void
    {
        $user = User::factory()->create();
        $city = City::factory()->create([
            'google_auth_code' => 'alter-code-278',
            'google_access_token' => 'alter-access-token-278',
            'google_refresh_token' => 'alter-refresh-token-278',
        ]);
        $this->app->instance(Google_Client::class, new NoRefreshTokenGoogleClient);
        $state = 'gültiger-state-ohne-refresh-278';

        $this->withSession([
            self::SESSION_KEY => [
                'state' => $state,
                'city_id' => $city->id,
                'user_id' => (string) $user->id,
                'next_step' => 'http://localhost/ziel',
                'code_verifier' => str_repeat('v', 43),
                'expires_at' => time() + 600,
            ],
        ])->actingAs($user)
            ->get(route('google-auth', ['state' => $state, 'code' => 'auth-code-278']))
            ->assertRedirect('http://localhost/ziel')
            ->assertSessionHas('error');

        $updatedCity = $city->fresh();
        self::assertNotNull($updatedCity);
        self::assertSame('', $updatedCity->google_access_token);
        self::assertSame('', $updatedCity->google_refresh_token);
        self::assertNull(Session::get(self::SESSION_KEY));
    }

    /** Ein manipulierter State wird abgelehnt und schreibt keine Tokens. */
    public function test_manipulated_state_is_rejected_without_token_exchange(): void
    {
        $user = User::factory()->create();
        $city = $this->createCityWithoutGoogleTokens();
        $client = new RecordingGoogleClient;
        $this->app->instance(Google_Client::class, $client);
        $this->withSession([
            self::SESSION_KEY => [
                'state' => 'erwarteter-state-278',
                'city_id' => $city->id,
                'user_id' => (string) $user->id,
                'next_step' => 'http://localhost/ziel',
                'code_verifier' => str_repeat('v', 43),
                'expires_at' => time() + 600,
            ],
        ])->actingAs($user)
            ->get(route('google-auth', ['state' => 'gefaelschter-state-278', 'code' => 'auth-code-278']))
            ->assertBadRequest();

        self::assertSame([], $client->codeExchange);
        self::assertNull($city->fresh()?->google_access_token);
    }

    /** Ein abgelaufener State wird abgelehnt und aus der Sitzung entfernt. */
    public function test_expired_state_is_rejected_and_discarded(): void
    {
        $user = User::factory()->create();
        $city = $this->createCityWithoutGoogleTokens();
        $client = new RecordingGoogleClient;
        $this->app->instance(Google_Client::class, $client);
        $this->withSession([
            self::SESSION_KEY => [
                'state' => 'abgelaufener-state-278',
                'city_id' => $city->id,
                'user_id' => (string) $user->id,
                'next_step' => 'http://localhost/ziel',
                'code_verifier' => str_repeat('v', 43),
                'expires_at' => time() - 1,
            ],
        ])->actingAs($user)
            ->get(route('google-auth', ['state' => 'abgelaufener-state-278', 'code' => 'auth-code-278']))
            ->assertBadRequest();

        self::assertSame([], $client->codeExchange);
        self::assertNull(Session::get(self::SESSION_KEY));
        self::assertNull($city->fresh()?->google_access_token);
    }

    /** Ein State aus einer fremden Sitzung wird für einen anderen Benutzer abgelehnt. */
    public function test_state_from_another_session_is_rejected(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $city = $this->createCityWithoutGoogleTokens();
        $client = new RecordingGoogleClient;
        $this->app->instance(Google_Client::class, $client);
        $this->withSession([
            self::SESSION_KEY => [
                'state' => 'fremder-state-278',
                'city_id' => $city->id,
                'user_id' => (string) $otherUser->id,
                'next_step' => 'http://localhost/ziel',
                'code_verifier' => str_repeat('v', 43),
                'expires_at' => time() + 600,
            ],
        ])->actingAs($user)
            ->get(route('google-auth', ['state' => 'fremder-state-278', 'code' => 'auth-code-278']))
            ->assertForbidden();

        self::assertSame([], $client->codeExchange);
        self::assertNull($city->fresh()?->google_access_token);
    }

    /** Der alte, aus dem Request lesbare JSON-State wird ohne Sitzung nicht mehr akzeptiert. */
    public function test_legacy_json_state_without_session_is_rejected(): void
    {
        $user = User::factory()->create();
        $city = $this->createCityWithoutGoogleTokens();
        $client = new RecordingGoogleClient;
        $this->app->instance(Google_Client::class, $client);

        $state = json_encode(['city' => $city->id, 'nextStep' => '/'], JSON_THROW_ON_ERROR);
        $this->actingAs($user)
            ->get(route('google-auth', ['state' => $state, 'code' => 'auth-code-278']))
            ->assertBadRequest();

        self::assertSame([], $client->codeExchange);
        self::assertNull($city->fresh()?->google_access_token);
    }

    /**
     * Erzeuge eine Gemeinde ohne gespeicherte Google-Zugangsdaten.
     *
     * Die Datenbankspalten für Google-Tokens haben als Legacy-Standardwert eine
     * leere Zeichenkette. Die Tests prüfen, dass ein abgelehnter Callback keine
     * Tokens schreibt; dafür werden die Spalten ausdrücklich auf null gesetzt.
     *
     * @return City Gemeinde ohne Google-Tokens.
     */
    private function createCityWithoutGoogleTokens(): City
    {
        return City::factory()->create([
            'google_auth_code' => null,
            'google_access_token' => null,
            'google_refresh_token' => null,
        ]);
    }

    /**
     * Lese die OAuth-Parameter aus der Weiterleitungsadresse.
     *
     * @param  string|null  $location  Location-Header der Antwort.
     * @return array<string, string> Query-Parameter als Zeichenketten.
     */
    private function authorizationQuery(?string $location): array
    {
        self::assertIsString($location);
        $query = parse_url($location, PHP_URL_QUERY);
        self::assertIsString($query);
        $parameters = [];
        parse_str($query, $parameters);

        /** @var array<string, string> $parameters */
        return $parameters;
    }
}
