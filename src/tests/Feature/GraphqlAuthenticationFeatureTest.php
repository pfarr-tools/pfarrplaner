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
use Illuminate\Support\Facades\DB;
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

        $recoveryUser = $this->graphqlUser([$city->id]);
        $recoveryToken = $this->graphqlPersonalToken($recoveryUser, [GraphqlScope::CALENDARS_READ]);
        $recoveryUser->forceFill(['two_factor_recovery_required_at' => now()])->save();
        $this->graphqlRequest($recoveryToken, '{ apiVersion }')
            ->assertStatus(401);
    }

    public function test_scoped_graphql_tokens_are_rejected_by_existing_api_extranet_caldav_and_ics_paths(): void
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id], ['email' => 'scoped-isolation@example.test']);
        $service = $this->quietService(['city_id' => $city->id, 'event_class' => 'service']);
        DB::table('calendar_connections')->insert([
            'user_id' => $user->getKey(),
            'title' => 'Kalender',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $scopedToken = $this->graphqlPersonalToken($user, [
            GraphqlScope::CALENDARS_READ,
            GraphqlScope::DOCUMENTS_READ,
        ]);
        $wildcardToken = $user->createToken('Allgemein')->plainTextToken;
        $legacyToken = 'legacy-token-compatible-'.$user->id;
        $user->forceFill(['api_token' => hash('sha256', $legacyToken)])->save();

        $this->flushHeaders();
        $this->withToken($scopedToken)
            ->getJson(route('api.cities.index'))
            ->assertUnauthorized();
        $this->flushHeaders();
        $this->withToken($scopedToken)
            ->patchJson(route('api.service.update', ['service' => $service->getKey()]), [])
            ->assertUnauthorized();
        $this->flushHeaders();
        $this->withToken($scopedToken)
            ->getJson('/extranet/user/sermons/headers')
            ->assertUnauthorized();
        $this->flushHeaders();
        $this->withServerVariables([
            'PHP_AUTH_USER' => 'scoped-isolation@example.test',
            'PHP_AUTH_PW' => $scopedToken,
        ])->call('OPTIONS', '/dav/')->assertUnauthorized();
        $this->flushHeaders();
        $this->get('/ical/private/Test/'.$scopedToken)->assertStatus(401);

        $this->flushHeaders();
        $this->withToken($wildcardToken)
            ->getJson(route('api.cities.index'))
            ->assertOk();
        $this->flushHeaders();
        $this->withToken($wildcardToken)
            ->getJson('/extranet/user/sermons/headers')
            ->assertOk();
        $this->flushHeaders();
        $this->withServerVariables([
            'PHP_AUTH_USER' => 'scoped-isolation@example.test',
            'PHP_AUTH_PW' => $wildcardToken,
        ])->call('OPTIONS', '/dav/')->assertOk();
        $this->flushHeaders();
        $this->withToken($legacyToken)
            ->getJson(route('api.cities.index'))
            ->assertOk();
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
