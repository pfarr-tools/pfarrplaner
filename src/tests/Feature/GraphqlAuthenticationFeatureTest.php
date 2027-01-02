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

use App\GraphQL\Auth\GraphqlScope;
use App\Models\Places\City;
use Tests\Support\GraphqlApiTestHelpers;
use Tests\TestCase;

/**
 * Prüft Authentifizierung, Token-Grenzen und Scope-Durchsetzung der GraphQL-API.
 */
final class GraphqlAuthenticationFeatureTest extends TestCase
{
    use GraphqlApiTestHelpers;

    public function test_missing_or_invalid_bearer_token_is_rejected_without_session_fallback(): void
    {
        $response = $this->graphqlRequest(null, '{ apiVersion }');
        $response->assertStatus(401)
            ->assertJsonPath('errors.0.extensions.code', 'UNAUTHENTICATED')
            ->assertHeader('WWW-Authenticate', 'Bearer realm="Pfarrplaner GraphQL"');
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $this->graphqlRequest('ungueltiger-token', '{ apiVersion }')
            ->assertStatus(401)
            ->assertJsonPath('errors.0.extensions.code', 'UNAUTHENTICATED');
    }

    public function test_wildcard_legacy_feed_and_write_scoped_tokens_are_rejected(): void
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id]);

        $wildcard = $user->createToken('Wildcard')->plainTextToken;
        $feed = $user->createToken('Feed', ['calendar:feed'])->plainTextToken;
        $write = $user->createToken('Write', ['calendars:write'])->plainTextToken;

        foreach ([$wildcard, $feed, $write, (string) $user->api_token] as $token) {
            $this->graphqlRequest($token, '{ apiVersion }')
                ->assertStatus(401)
                ->assertJsonPath('errors.0.extensions.code', 'UNAUTHENTICATED');
        }
    }

    public function test_scoped_personal_token_is_accepted_and_revocation_takes_effect_immediately(): void
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id]);
        $newToken = $user->createToken('GraphQL-Skript', [
            GraphqlScope::CALENDARS_READ->value,
            GraphqlScope::SERVICES_READ->value,
        ]);
        $token = $newToken->plainTextToken;

        $response = $this->graphqlRequest(
            $token,
            '{ apiVersion viewer { subjectType scopes } }',
        )->assertOk();
        $response->assertJsonPath('data.apiVersion', '1.0.0')
            ->assertJsonPath('data.viewer.subjectType', 'user')
            ->assertJsonPath('data.viewer.scopes', ['calendars:read', 'services:read']);
        self::assertStringNotContainsString($token, (string) $response->getContent());

        $newToken->accessToken->delete();
        $this->graphqlRequest($token, '{ apiVersion }')
            ->assertStatus(401);
    }

    public function test_locked_account_and_expired_personal_token_are_rejected(): void
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id]);
        $newToken = $user->createToken('GraphQL', [GraphqlScope::CALENDARS_READ->value]);
        $token = $newToken->plainTextToken;

        $newToken->accessToken->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->graphqlRequest($token, '{ apiVersion }')
            ->assertStatus(401);

        $freshToken = $user->createToken('GraphQL-2', [GraphqlScope::CALENDARS_READ->value])->plainTextToken;
        $user->forceFill(['is_locked' => true])->save();
        $this->graphqlRequest($freshToken, '{ apiVersion }')
            ->assertStatus(401);
    }

    public function test_scope_matrix_enforces_default_deny(): void
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id]);
        $token = $this->graphqlPersonalToken($user, [GraphqlScope::CALENDARS_READ]);

        $this->graphqlRequest($token, '{ viewer { subjectType } }')
            ->assertOk();

        $forbiddenQueries = [
            '{ services(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") { nodes { id } } }',
            '{ places { nodes { id } } }',
            '{ organizations { nodes { id } } }',
            '{ document(id: "invalid") { id } }',
        ];
        foreach ($forbiddenQueries as $query) {
            $this->graphqlRequest($token, $query)
                ->assertOk()
                ->assertJsonPath('errors.0.extensions.code', 'FORBIDDEN');
        }
    }

    public function test_nested_sensitive_field_requires_additional_scope(): void
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id]);
        $entry = $this->calendarEntry([$city->id]);
        $token = $this->graphqlPersonalToken($user, [GraphqlScope::CALENDARS_READ]);

        $this->graphqlRequest(
            $token,
            '{ calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") { nodes { id places { id } } } }',
        )->assertOk()->assertJsonPath('errors.0.extensions.code', 'FORBIDDEN');

        $tokenWithPlaces = $this->graphqlPersonalToken($user, [
            GraphqlScope::CALENDARS_READ,
            GraphqlScope::PLACES_READ,
        ]);
        $response = $this->graphqlRequest(
            $tokenWithPlaces,
            '{ calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") { nodes { id places { id } } } }',
        )->assertOk();
        self::assertIsString($response->json('data.calendarEntries.nodes.0.id'));
        self::assertNotSame($entry->uuid, $response->json('data.calendarEntries.nodes.0.id'));
    }
}
