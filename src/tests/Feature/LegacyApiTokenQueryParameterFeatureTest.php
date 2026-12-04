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
use Tests\TestCase;

/** Prüft, dass Legacy-API-Tokens ausschließlich im Header und nicht im Query-String wirken. */
final class LegacyApiTokenQueryParameterFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** Ein gültiger Token im Query-String darf nicht mehr authentifizieren. */
    public function test_legacy_token_in_query_string_is_rejected(): void
    {
        $token = 'query-token-271-nicht-mehr-gueltig';
        $user = User::factory()->create(['api_token' => $token]);
        $user->cities()->attach(City::factory()->create()->id);

        $this->getJson(route('api.cities.index', ['api_token' => $token]))
            ->assertUnauthorized();
    }

    /** Ein ungültiger Header-Token darf nicht durch einen gültigen Query-Token ersetzt werden. */
    public function test_invalid_bearer_token_does_not_fall_back_to_query_token(): void
    {
        $token = 'query-token-271-kein-fallback';
        $user = User::factory()->create(['api_token' => $token]);
        $user->cities()->attach(City::factory()->create()->id);

        $this->withToken('ungueltiger-header-token-271')
            ->getJson(route('api.cities.index', ['api_token' => $token]))
            ->assertUnauthorized();
    }

    /** Ein Legacy-Klartexttoken im Authorization-Header authentifiziert weiterhin. */
    public function test_legacy_plaintext_token_in_bearer_header_still_authenticates(): void
    {
        $token = 'header-token-271-klartext';
        $user = User::factory()->create(['api_token' => $token]);
        $user->cities()->attach(City::factory()->create()->id);

        $this->withToken($token)
            ->getJson(route('api.cities.index'))
            ->assertOk();
    }

    /** Ein gehashter Legacy-Token im Authorization-Header authentifiziert weiterhin. */
    public function test_hashed_legacy_token_in_bearer_header_still_authenticates(): void
    {
        $token = 'header-token-271-gehasht';
        $user = User::factory()->create(['api_token' => hash('sha256', $token)]);
        $user->cities()->attach(City::factory()->create()->id);

        $this->withToken($token)
            ->getJson(route('api.cities.index'))
            ->assertOk();
    }

    /** Ein Sanctum-Token im Authorization-Header authentifiziert weiterhin. */
    public function test_sanctum_token_in_bearer_header_still_authenticates(): void
    {
        $user = User::factory()->create();
        $user->cities()->attach(City::factory()->create()->id);
        $token = $user->createToken('integration-271')->plainTextToken;

        $this->withToken($token)
            ->getJson(route('api.cities.index'))
            ->assertOk();
    }

    /** Die angemeldete Sitzung authentifiziert die API weiterhin ohne Token. */
    public function test_session_authentication_still_works(): void
    {
        $user = User::factory()->create();
        $user->cities()->attach(City::factory()->create()->id);

        $this->actingAs($user)
            ->withHeader('Origin', 'http://localhost')
            ->getJson(route('api.cities.index'))
            ->assertOk();
    }
}
