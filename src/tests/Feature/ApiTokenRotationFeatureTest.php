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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Prüft den Übergang vom statischen Legacy-Token zu rotierbaren Sanctum-Tokens.
 *
 * Der alte Bearer-Wert bleibt während der Gnadenfrist gültig; das neue Token
 * wird genau einmal im Antwort-Header geliefert und danach abgelehnt.
 */
final class ApiTokenRotationFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** Beim ersten Header-Login wird ein Sanctum-Token im Antwort-Header geliefert. */
    public function test_first_legacy_header_login_returns_a_rotated_sanctum_token(): void
    {
        $legacyToken = 'legacy-token-fuer-rotation-2026';
        $user = $this->userWithCity(['api_token' => $legacyToken]);

        $response = $this->withToken($legacyToken)
            ->getJson(route('api.cities.index'))
            ->assertOk()
            ->assertHeader('X-Rotated-Api-Token');

        $newToken = $response->headers->get('X-Rotated-Api-Token');
        self::assertIsString($newToken);
        $personalAccessToken = PersonalAccessToken::findToken($newToken);
        self::assertNotNull($personalAccessToken);
        self::assertSame($user->getKey(), $personalAccessToken->tokenable_id);
        self::assertSame('API-Token', $personalAccessToken->name);
    }

    /** Das rotierte Token funktioniert sofort und der Legacy-Wert bleibt vorläufig gültig. */
    public function test_rotated_token_and_legacy_token_both_work_during_the_grace_period(): void
    {
        config(['auth.api_token_rotation.grace_minutes' => 60]);
        $legacyToken = 'legacy-token-mit-gnadenfrist';
        $user = $this->userWithCity(['api_token' => $legacyToken]);

        $response = $this->withToken($legacyToken)
            ->getJson(route('api.cities.index'))
            ->assertOk();
        $newToken = $response->headers->get('X-Rotated-Api-Token');
        self::assertIsString($newToken);

        $this->withToken($newToken)->getJson(route('api.cities.index'))->assertOk();
        $this->withToken($legacyToken)->getJson(route('api.cities.index'))->assertOk();
    }

    /**
     * Nach Ablauf der Gnadenfrist wird die Legacy-Zugangsdaten abgelehnt.
     *
     * Der Test-Client führt mehrere Anfragen im selben Applikationscontainer
     * aus; der Auth-Guard behält dabei die zuletzt authentifizierte Identität.
     * Die Guards werden daher vor jeder weiteren Anfrage verworfen, damit der
     * Legacy-Guard die geänderte Gnadenfrist tatsächlich erneut prüft.
     */
    public function test_legacy_token_is_rejected_after_the_grace_period(): void
    {
        $legacyToken = 'legacy-token-nach-gnadenfrist';
        $user = $this->userWithCity(['api_token' => $legacyToken]);

        $response = $this->withToken($legacyToken)
            ->getJson(route('api.cities.index'))
            ->assertOk();
        $newToken = $response->headers->get('X-Rotated-Api-Token');
        self::assertIsString($newToken);

        config(['auth.api_token_rotation.grace_minutes' => 0]);

        Auth::forgetGuards();
        $this->withToken($legacyToken)->getJson(route('api.cities.index'))->assertUnauthorized();

        Auth::forgetGuards();
        $this->withToken($newToken)->getJson(route('api.cities.index'))->assertOk();
    }

    /** Bereits gehashte Legacy-Werte werden ohne Klartextkenntnis rotiert. */
    public function test_hashed_legacy_token_is_rotated_from_the_bearer_header(): void
    {
        $legacyToken = 'gehashter-legacy-token-fuer-rotation';
        $user = $this->userWithCity(['api_token' => hash('sha256', $legacyToken)]);

        $response = $this->withToken($legacyToken)
            ->getJson(route('api.cities.index'))
            ->assertOk();

        $newToken = $response->headers->get('X-Rotated-Api-Token');
        self::assertIsString($newToken);
        self::assertNotNull(PersonalAccessToken::findToken($newToken));
        self::assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->getKey(),
            'name' => 'API-Token',
        ]);
    }

    /** Ein reiner Sanctum-Client erhält keinen Rotations-Header. */
    public function test_sanctum_token_client_is_not_asked_to_rotate(): void
    {
        $user = $this->userWithCity();
        $token = $user->createToken('integration-272')->plainTextToken;

        $this->withToken($token)
            ->getJson(route('api.cities.index'))
            ->assertOk()
            ->assertHeaderMissing('X-Rotated-Api-Token');
    }

    /** Ein Token im Query-String bleibt auch während der Rotation wirkungslos. */
    public function test_legacy_token_in_query_string_is_still_rejected(): void
    {
        $legacyToken = 'query-token-bleibt-verboten-272';
        $user = $this->userWithCity(['api_token' => $legacyToken]);

        $this->getJson(route('api.cities.index', ['api_token' => $legacyToken]))
            ->assertUnauthorized();
    }

    /**
     * Erzeugt einen Nutzer mit der für den API-Test nötigen Gemeindezuordnung.
     *
     * @param  array<string, mixed>  $attributes  Zusätzliche Nutzerattribute.
     * @return User Angelegter Benutzer.
     */
    private function userWithCity(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->cities()->attach(City::factory()->create()->id);

        return $user;
    }
}
