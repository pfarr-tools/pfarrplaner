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

use App\Calendar\Enums\CalendarEntryVisibility;
use App\GraphQL\Auth\AuthorizationRequestData;
use App\GraphQL\Auth\GraphqlScope;
use App\GraphQL\Auth\OAuthAuthorizationService;
use App\GraphQL\Auth\OAuthClientService;
use App\GraphQL\Auth\OAuthError;
use App\GraphQL\Support\GraphqlIdCodec;
use App\Models\GraphqlDocumentDownloadGrant;
use App\Models\OAuthAccessToken;
use App\Models\OAuthClient;
use App\Models\OAuthRefreshToken;
use App\Models\Organization;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\Support\GraphqlApiTestHelpers;
use Tests\TestCase;

/**
 * Prüft OAuth-2.0-Flows, Token-Lebenszyklus, Organisationsgrenzen und negative Fälle.
 */
final class OAuthFlowFeatureTest extends TestCase
{
    use GraphqlApiTestHelpers;
    use RefreshDatabase;

    public function test_redirect_uri_validation_is_strict_and_blocks_insecure_targets(): void
    {
        $user = $this->graphqlUser();
        $clients = app(OAuthClientService::class);

        $invalid = [
            'http://client.example/callback',
            'https://client.example/callback#fragment',
            'https://*.example/callback',
            'https://user:pass@client.example/callback',
            'ftp://client.example/callback',
            'https://client.example/callback?x=*',
            '',
        ];
        foreach ($invalid as $uri) {
            try {
                $clients->registerUserClient(
                    $user,
                    'Ungültig',
                    [$uri],
                    [GraphqlScope::CALENDARS_READ->value],
                );
                self::fail('Ungültige Redirect-URI wurde akzeptiert: '.$uri);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $registration = $clients->registerUserClient(
            $user,
            'Lokal',
            ['http://localhost:8080/callback', 'https://client.example/cb'],
            [GraphqlScope::CALENDARS_READ->value],
        );
        self::assertSame(['http://localhost:8080/callback', 'https://client.example/cb'], $registration->client->redirect_uris);
        $this->assertNull($registration->plainSecret);
        $this->assertStringStartsWith('ppc_', $registration->client->client_id);

        try {
            $clients->registerUserClient(
                $user,
                'Schreibscope',
                ['https://client.example/cb'],
                ['calendars:write'],
            );
            self::fail('Schreibscope wurde akzeptiert.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_authorization_code_with_pkce_issues_short_lived_hashed_tokens(): void
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id]);
        $clients = app(OAuthClientService::class);
        $redirectUri = 'https://client.example/cb';
        $registration = $clients->registerUserClient(
            $user,
            'Test-Client',
            [$redirectUri],
            [GraphqlScope::CALENDARS_READ->value, GraphqlScope::SERVICES_READ->value],
        );
        $client = $registration->client;
        $verifier = $this->verifier();
        $this->flushHeaders();
        $this->actingAs($user)->get(route('oauth.authorize', [
            'response_type' => 'code',
            'client_id' => $client->client_id,
            'redirect_uri' => $redirectUri,
            'scope' => 'calendars:read services:read',
            'state' => 'state-test',
            'code_challenge' => $this->challenge($verifier),
            'code_challenge_method' => 'S256',
        ]))->assertOk();
        $code = $this->approvedCode($user, $client, $redirectUri, $verifier);

        $this->flushHeaders();
        $response = $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $verifier,
        ]);
        $response->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('expires_in', 900)
            ->assertJsonPath('scope', 'calendars:read services:read');
        $accessToken = $response->json('access_token');
        $refreshToken = $response->json('refresh_token');
        self::assertIsString($accessToken);
        self::assertIsString($refreshToken);
        $this->assertDatabaseHas('oauth_access_tokens', [
            'token_hash' => hash('sha256', $accessToken),
        ]);
        $this->assertDatabaseMissing('oauth_access_tokens', [
            'token_hash' => $accessToken,
        ]);

        $this->graphqlRequest($accessToken, '{ viewer { subjectType scopes } }')
            ->assertOk()
            ->assertJsonPath('data.viewer.subjectType', 'user')
            ->assertJsonPath('data.viewer.scopes', ['calendars:read', 'services:read']);
    }

    public function test_authorization_code_negative_cases_and_no_legacy_flows(): void
    {
        $user = $this->graphqlUser();
        $clients = app(OAuthClientService::class);
        $redirectUri = 'https://client.example/cb';
        $client = $clients->registerUserClient(
            $user,
            'Negativ-Client',
            [$redirectUri],
            [GraphqlScope::CALENDARS_READ->value],
        )->client;

        $this->flushHeaders();
        $this->get(route('oauth.authorize', [
            'response_type' => 'code',
            'client_id' => $client->client_id,
            'redirect_uri' => 'https://evil.example/cb',
            'scope' => 'calendars:read',
            'code_challenge' => $this->challenge($this->verifier()),
            'code_challenge_method' => 'S256',
        ]))->assertStatus(302);
        $this->flushHeaders();
        $this->actingAs($user)->get(route('oauth.authorize', [
            'response_type' => 'code',
            'client_id' => $client->client_id,
            'redirect_uri' => 'https://evil.example/cb',
            'scope' => 'calendars:read',
            'code_challenge' => $this->challenge($this->verifier()),
            'code_challenge_method' => 'S256',
        ]))->assertStatus(400);

        $this->flushHeaders();
        $this->actingAs($user)->get(route('oauth.authorize', [
            'response_type' => 'token',
            'client_id' => $client->client_id,
            'redirect_uri' => $redirectUri,
            'scope' => 'calendars:read',
            'state' => 'abc',
            'code_challenge' => $this->challenge($this->verifier()),
            'code_challenge_method' => 'S256',
        ]))->assertRedirect();
        $location = (string) $this->actingAs($user)->get(route('oauth.authorize', [
            'response_type' => 'token',
            'client_id' => $client->client_id,
            'redirect_uri' => $redirectUri,
            'scope' => 'calendars:read',
            'state' => 'abc',
            'code_challenge' => $this->challenge($this->verifier()),
            'code_challenge_method' => 'S256',
        ]))->headers->get('Location');
        self::assertStringContainsString('error=invalid_request', $location);
        self::assertStringContainsString('state=abc', $location);

        $verifier = $this->verifier();
        $code = $this->approvedCode($user, $client, $redirectUri, $verifier);
        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => str_repeat('x', 64),
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $verifier,
        ])->assertOk();
        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $verifier,
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'password',
            'client_id' => $client->client_id,
            'username' => 'user',
            'password' => 'secret',
        ])->assertStatus(400)->assertJsonPath('error', 'unsupported_grant_type');

        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'client_credentials',
            'client_id' => $client->client_id,
        ])->assertStatus(400)->assertJsonPath('error', 'unsupported_grant_type');
    }

    public function test_authorization_denial_and_confidential_client_secret_are_enforced(): void
    {
        $user = $this->graphqlUser();
        $redirectUri = 'https://client.example/cb';
        $registration = app(OAuthClientService::class)->registerUserClient(
            $user,
            'Vertraulich',
            [$redirectUri],
            [GraphqlScope::CALENDARS_READ->value],
            OAuthClientService::AUTH_METHOD_BASIC,
        );
        $client = $registration->client;
        $secret = $registration->plainSecret;
        self::assertIsString($secret);
        self::assertNotSame($secret, $client->secret_hash);
        self::assertSame(hash('sha256', $secret), $client->secret_hash);

        $verifier = $this->verifier();
        $params = [
            'response_type' => 'code',
            'client_id' => $client->client_id,
            'redirect_uri' => $redirectUri,
            'scope' => 'calendars:read',
            'state' => 'state-1',
            'code_challenge' => $this->challenge($verifier),
            'code_challenge_method' => 'S256',
            'decision' => 'deny',
        ];
        $this->flushHeaders();
        $deny = $this->actingAs($user)->post(route('oauth.authorize.approve'), $params);
        $deny->assertStatus(302);
        self::assertStringContainsString('error=access_denied', (string) $deny->headers->get('Location'));

        $code = $this->approvedCode($user, $client, $redirectUri, $verifier);

        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $verifier,
        ])->assertStatus(401)->assertJsonPath('error', 'invalid_client');

        $this->flushHeaders();
        $this->withHeaders(['Authorization' => 'Basic '.base64_encode($client->client_id.':falsch')])
            ->postJson(route('oauth.token'), [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
                'code_verifier' => $verifier,
            ])->assertStatus(401)->assertJsonPath('error', 'invalid_client');

        $this->flushHeaders();
        $this->withHeaders(['Authorization' => 'Basic '.base64_encode($client->client_id.':'.$secret)])
            ->postJson(route('oauth.token'), [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
                'code_verifier' => $verifier,
            ])->assertOk()->assertJsonStructure(['access_token', 'refresh_token', 'expires_in']);
    }

    public function test_refresh_rotation_reuse_detection_and_revocation(): void
    {
        $user = $this->graphqlUser();
        $redirectUri = 'https://client.example/cb';
        $client = app(OAuthClientService::class)->registerUserClient(
            $user,
            'Rotation',
            [$redirectUri],
            [GraphqlScope::CALENDARS_READ->value],
        )->client;
        $verifier = $this->verifier();
        $code = $this->approvedCode($user, $client, $redirectUri, $verifier);
        $this->flushHeaders();
        $first = $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $verifier,
        ])->assertOk();
        $accessOne = $first->json('access_token');
        $refreshOne = $first->json('refresh_token');
        self::assertIsString($accessOne);
        self::assertIsString($refreshOne);

        $this->flushHeaders();
        $second = $this->postJson(route('oauth.token'), [
            'grant_type' => 'refresh_token',
            'client_id' => $client->client_id,
            'refresh_token' => $refreshOne,
        ])->assertOk();
        $refreshTwo = $second->json('refresh_token');
        $accessTwo = $second->json('access_token');
        self::assertIsString($refreshTwo);
        self::assertIsString($accessTwo);
        self::assertNotSame($refreshOne, $refreshTwo);

        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'refresh_token',
            'client_id' => $client->client_id,
            'refresh_token' => $refreshOne,
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'refresh_token',
            'client_id' => $client->client_id,
            'refresh_token' => $refreshTwo,
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        $this->graphqlRequest($accessOne, '{ apiVersion }')->assertStatus(401);
        $this->graphqlRequest($accessTwo, '{ apiVersion }')->assertStatus(401);
        $this->flushHeaders();
        $this->postJson(route('oauth.introspect'), [
            'client_id' => $client->client_id,
            'token' => $accessTwo,
        ])->assertOk()->assertJsonPath('active', false);

        $freshVerifier = $this->verifier();
        $freshCode = $this->approvedCode($user, $client, $redirectUri, $freshVerifier);
        $this->flushHeaders();
        $fresh = $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $freshCode,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $freshVerifier,
        ])->assertOk();
        $freshAccess = $fresh->json('access_token');
        self::assertIsString($freshAccess);
        $this->graphqlRequest($freshAccess, '{ apiVersion }')->assertOk();

        $this->flushHeaders();
        $this->postJson(route('oauth.revoke'), [
            'client_id' => $client->client_id,
            'token' => $freshAccess,
        ])->assertOk();
        $this->graphqlRequest($freshAccess, '{ apiVersion }')->assertStatus(401);

        $this->flushHeaders();
        $this->postJson(route('oauth.introspect'), [
            'client_id' => $client->client_id,
            'token' => $freshAccess,
        ])->assertOk()->assertJsonPath('active', false);
    }

    public function test_secret_rotation_and_client_deactivation_revoke_tokens(): void
    {
        $user = $this->graphqlUser();
        $redirectUri = 'https://client.example/cb';
        $clients = app(OAuthClientService::class);
        $registration = $clients->registerUserClient(
            $user,
            'Secret',
            [$redirectUri],
            [GraphqlScope::CALENDARS_READ->value],
            OAuthClientService::AUTH_METHOD_BASIC,
        );
        $client = $registration->client;
        $oldSecret = $registration->plainSecret;
        self::assertIsString($oldSecret);
        $verifier = $this->verifier();
        $code = $this->approvedCode($user, $client, $redirectUri, $verifier);
        $this->flushHeaders();
        $tokens = $this->withHeaders(['Authorization' => 'Basic '.base64_encode($client->client_id.':'.$oldSecret)])
            ->postJson(route('oauth.token'), [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
                'code_verifier' => $verifier,
            ])->assertOk();
        $accessToken = $tokens->json('access_token');
        self::assertIsString($accessToken);

        $rotated = $clients->rotateSecret($user, $client);
        self::assertIsString($rotated->plainSecret);
        self::assertNotSame($oldSecret, $rotated->plainSecret);
        $this->graphqlRequest($accessToken, '{ apiVersion }')->assertStatus(401);

        $this->flushHeaders();
        $this->withHeaders(['Authorization' => 'Basic '.base64_encode($client->client_id.':'.$oldSecret)])
            ->postJson(route('oauth.introspect'), ['token' => $accessToken])
            ->assertStatus(401);
        $this->flushHeaders();
        $this->withHeaders(['Authorization' => 'Basic '.base64_encode($client->client_id.':'.$rotated->plainSecret)])
            ->postJson(route('oauth.introspect'), ['token' => $accessToken])
            ->assertOk()->assertJsonPath('active', false);

        $clients->deactivate($user, $client->refresh());
        try {
            $clients->authenticateClient($client->client_id, $rotated->plainSecret);
            self::fail('Deaktivierter Client wurde akzeptiert.');
        } catch (OAuthError $error) {
            self::assertSame('invalid_client', $error->error);
        }
    }

    public function test_organization_client_credentials_are_scoped_and_not_bound_to_creator(): void
    {
        $cityA = City::factory()->createOne();
        $cityB = City::factory()->createOne();
        $cityC = City::factory()->createOne();
        $admin = $this->graphqlUser([$cityA->id, $cityB->id]);
        $admin->cities()->syncWithoutDetaching([
            $cityA->id => ['permission' => 'a'],
            $cityB->id => ['permission' => 'a'],
        ]);
        $admin2 = $this->graphqlUser([$cityA->id]);
        $admin2->cities()->syncWithoutDetaching([$cityA->id => ['permission' => 'a']]);
        $orgA = Organization::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'parish',
            'name' => 'Organisation A',
            'legacy_city_id' => $cityA->id,
        ]);
        $orgC = Organization::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'parish',
            'name' => 'Unterorganisation C',
            'legacy_city_id' => $cityC->id,
        ]);
        DB::table('organization_relations')->insert([
            'parent_organization_id' => $orgA->id,
            'child_organization_id' => $orgC->id,
            'relation_type' => 'member',
            'valid_from' => now('Europe/Berlin')->toDateString(),
            'valid_to' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->calendarEntry([$cityA->id], CalendarEntryVisibility::PUBLIC, ['title' => 'Sichtbar A']);
        $this->calendarEntry([$cityC->id], CalendarEntryVisibility::PUBLIC, ['title' => 'Sichtbar C']);
        $this->calendarEntry([$cityB->id], CalendarEntryVisibility::PUBLIC, ['title' => 'Fremd B']);

        $clients = app(OAuthClientService::class);
        try {
            $clients->registerOrganizationClient(
                $this->graphqlUser([$cityB->id]),
                $orgA,
                'Nicht erlaubt',
                [GraphqlScope::CALENDARS_READ->value],
            );
            self::fail('Nicht-Administrator konnte Organisationsclient anlegen.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $registration = $clients->registerOrganizationClient(
            $admin,
            $orgA,
            'Org-Dienstkonto',
            [GraphqlScope::CALENDARS_READ->value],
        );
        $client = $registration->client;
        $secret = $registration->plainSecret;
        self::assertIsString($secret);
        self::assertSame($orgA->id, $client->organization_id);

        $this->flushHeaders();
        $tokenResponse = $this->withHeaders([
            'Authorization' => 'Basic '.base64_encode($client->client_id.':'.$secret),
        ])->postJson(route('oauth.token'), [
            'grant_type' => 'client_credentials',
            'scope' => 'calendars:read',
        ])->assertOk()->assertJsonPath('scope', 'calendars:read');
        $accessToken = $tokenResponse->json('access_token');
        self::assertIsString($accessToken);
        $this->assertDatabaseHas('oauth_access_tokens', [
            'token_hash' => hash('sha256', $accessToken),
            'organization_id' => $orgA->id,
        ]);

        $response = $this->graphqlRequest(
            $accessToken,
            '{ calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") { nodes { title } } }',
        )->assertOk();
        $titles = $response->json('data.calendarEntries.nodes');
        self::assertIsArray($titles);
        $names = array_map(static fn (mixed $node): string => is_array($node) && is_string($node['title'] ?? null) ? $node['title'] : '', $titles);
        self::assertContains('Sichtbar A', $names);
        self::assertContains('Sichtbar C', $names);
        self::assertNotContains('Fremd B', $names);

        $this->graphqlRequest(
            $accessToken,
            '{ calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z", filter: { cityIds: ["ungueltig"] }) { nodes { title } } }',
        )->assertOk()->assertJsonPath('errors.0.extensions.code', 'INVALID_ARGUMENT');

        $foreignCityId = GraphqlIdCodec::encode('city', $cityB->id);
        $this->graphqlRequest(
            $accessToken,
            '{ calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z", filter: { cityIds: ["'.$foreignCityId.'"] }) { nodes { title } } }',
        )->assertOk()->assertJsonPath('data.calendarEntries.nodes', []);

        $admin->cities()->detach($cityA->id);
        $admin->cities()->detach($cityB->id);
        $this->flushHeaders();
        $this->withHeaders([
            'Authorization' => 'Basic '.base64_encode($client->client_id.':'.$secret),
        ])->postJson(route('oauth.token'), [
            'grant_type' => 'client_credentials',
            'scope' => 'calendars:read',
        ])->assertOk();

        $clients->deactivate($admin2, $client->refresh());
        $this->graphqlRequest($accessToken, '{ apiVersion }')->assertStatus(401);
    }

    public function test_authorization_code_expiry_redirect_mismatch_and_locked_user_are_rejected(): void
    {
        $user = $this->graphqlUser();
        $redirectUri = 'https://client.example/cb';
        $client = app(OAuthClientService::class)->registerUserClient(
            $user,
            'Code-Lifecycle',
            [$redirectUri],
            [GraphqlScope::CALENDARS_READ->value],
        )->client;

        $expiredVerifier = $this->verifier();
        $expiredCode = $this->approvedCode($user, $client, $redirectUri, $expiredVerifier);
        DB::table('oauth_authorization_codes')
            ->where('code_hash', hash('sha256', $expiredCode))
            ->update(['expires_at' => now()->subMinute()]);
        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $expiredCode,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $expiredVerifier,
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        $verifier = $this->verifier();
        $code = $this->approvedCode($user, $client, $redirectUri, $verifier);
        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $code,
            'redirect_uri' => 'https://client.example/other',
            'code_verifier' => $verifier,
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $verifier,
        ])->assertOk();

        $lockedVerifier = $this->verifier();
        $lockedCode = $this->approvedCode($user, $client, $redirectUri, $lockedVerifier);
        $user->forceFill(['is_locked' => true])->save();
        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $lockedCode,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $lockedVerifier,
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    }

    public function test_introspection_reflects_locked_users_client_scopes_and_inactive_organizations(): void
    {
        $user = $this->graphqlUser();
        $redirectUri = 'https://client.example/cb';
        $client = app(OAuthClientService::class)->registerUserClient(
            $user,
            'Introspect-Client',
            [$redirectUri],
            [GraphqlScope::CALENDARS_READ->value],
        )->client;
        $verifier = $this->verifier();
        $code = $this->approvedCode($user, $client, $redirectUri, $verifier);
        $this->flushHeaders();
        $tokens = $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $verifier,
        ])->assertOk();
        $accessToken = $tokens->json('access_token');
        self::assertIsString($accessToken);

        $this->flushHeaders();
        $this->postJson(route('oauth.introspect'), [
            'client_id' => $client->client_id,
            'token' => $accessToken,
        ])->assertOk()->assertJsonPath('active', true);

        $user->forceFill(['is_locked' => true])->save();
        $this->graphqlRequest($accessToken, '{ apiVersion }')->assertStatus(401);
        $this->flushHeaders();
        $this->postJson(route('oauth.introspect'), [
            'client_id' => $client->client_id,
            'token' => $accessToken,
        ])->assertOk()->assertJsonPath('active', false);
        $user->forceFill(['is_locked' => false])->save();

        $client->forceFill(['scopes' => [GraphqlScope::SERVICES_READ->value]])->save();
        $this->graphqlRequest($accessToken, '{ apiVersion }')->assertStatus(401);
        $this->flushHeaders();
        $this->postJson(route('oauth.introspect'), [
            'client_id' => $client->client_id,
            'token' => $accessToken,
        ])->assertOk()->assertJsonPath('active', false);

        $city = City::factory()->createOne();
        $admin = $this->graphqlUser([$city->id]);
        $admin->cities()->syncWithoutDetaching([$city->id => ['permission' => 'a']]);
        $organization = Organization::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'parish',
            'name' => 'Organisation Introspect',
            'legacy_city_id' => $city->id,
        ]);
        $registration = app(OAuthClientService::class)->registerOrganizationClient(
            $admin,
            $organization,
            'Org-Introspect',
            [GraphqlScope::CALENDARS_READ->value],
        );
        $secret = $registration->plainSecret;
        self::assertIsString($secret);
        $this->flushHeaders();
        $orgTokens = $this->withHeaders([
            'Authorization' => 'Basic '.base64_encode($registration->client->client_id.':'.$secret),
        ])->postJson(route('oauth.token'), [
            'grant_type' => 'client_credentials',
            'scope' => 'calendars:read',
        ])->assertOk();
        $orgAccess = $orgTokens->json('access_token');
        self::assertIsString($orgAccess);
        $organization->forceFill(['valid_to' => now('Europe/Berlin')->subDay()->toDateString()])->save();
        $this->graphqlRequest($orgAccess, '{ apiVersion }')->assertStatus(401);
        $this->flushHeaders();
        $this->withHeaders([
            'Authorization' => 'Basic '.base64_encode($registration->client->client_id.':'.$secret),
        ])->postJson(route('oauth.introspect'), ['token' => $orgAccess])
            ->assertOk()->assertJsonPath('active', false);
    }

    public function test_client_authentication_methods_query_parameters_and_multiple_credentials_are_enforced(): void
    {
        $user = $this->graphqlUser();
        $redirectUri = 'https://client.example/cb';
        $clients = app(OAuthClientService::class);

        $public = $clients->registerUserClient(
            $user,
            'Public-Auth',
            [$redirectUri],
            [GraphqlScope::CALENDARS_READ->value],
        )->client;
        $publicVerifier = $this->verifier();
        $publicCode = $this->approvedCode($user, $public, $redirectUri, $publicVerifier);
        $this->flushHeaders();
        $this->withHeaders(['Authorization' => 'Basic '.base64_encode($public->client_id.':secret')])
            ->postJson(route('oauth.token'), [
                'grant_type' => 'authorization_code',
                'code' => $publicCode,
                'redirect_uri' => $redirectUri,
                'code_verifier' => $publicVerifier,
            ])->assertStatus(401)->assertJsonPath('error', 'invalid_client');
        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $public->client_id,
            'client_secret' => 'secret',
            'code' => $publicCode,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $publicVerifier,
        ])->assertStatus(401)->assertJsonPath('error', 'invalid_client');

        $basicRegistration = $clients->registerUserClient(
            $user,
            'Basic-Auth',
            [$redirectUri],
            [GraphqlScope::CALENDARS_READ->value],
            OAuthClientService::AUTH_METHOD_BASIC,
        );
        $basic = $basicRegistration->client;
        $basicSecret = $basicRegistration->plainSecret;
        self::assertIsString($basicSecret);
        $basicVerifier = $this->verifier();
        $basicCode = $this->approvedCode($user, $basic, $redirectUri, $basicVerifier);
        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $basic->client_id,
            'client_secret' => $basicSecret,
            'code' => $basicCode,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $basicVerifier,
        ])->assertStatus(401)->assertJsonPath('error', 'invalid_client');
        $this->flushHeaders();
        $this->withHeaders(['Authorization' => 'Basic '.base64_encode($basic->client_id.':'.$basicSecret)])
            ->postJson(route('oauth.token'), [
                'grant_type' => 'authorization_code',
                'client_id' => $basic->client_id,
                'code' => $basicCode,
                'redirect_uri' => $redirectUri,
                'code_verifier' => $basicVerifier,
            ])->assertStatus(400)->assertJsonPath('error', 'invalid_request');

        $postRegistration = $clients->registerUserClient(
            $user,
            'Post-Auth',
            [$redirectUri],
            [GraphqlScope::CALENDARS_READ->value],
            OAuthClientService::AUTH_METHOD_POST,
        );
        $post = $postRegistration->client;
        $postSecret = $postRegistration->plainSecret;
        self::assertIsString($postSecret);
        $postVerifier = $this->verifier();
        $postCode = $this->approvedCode($user, $post, $redirectUri, $postVerifier);
        $this->flushHeaders();
        $this->withHeaders(['Authorization' => 'Basic '.base64_encode($post->client_id.':'.$postSecret)])
            ->postJson(route('oauth.token'), [
                'grant_type' => 'authorization_code',
                'code' => $postCode,
                'redirect_uri' => $redirectUri,
                'code_verifier' => $postVerifier,
            ])->assertStatus(401)->assertJsonPath('error', 'invalid_client');
        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $post->client_id,
            'client_secret' => $postSecret,
            'code' => $postCode,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $postVerifier,
        ])->assertOk();

        $queryVerifier = $this->verifier();
        $queryCode = $this->approvedCode($user, $public, $redirectUri, $queryVerifier);
        $this->flushHeaders();
        $this->postJson(route('oauth.token', [
            'grant_type' => 'authorization_code',
            'client_id' => $public->client_id,
            'code' => $queryCode,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $queryVerifier,
        ]), [])->assertStatus(400)->assertJsonPath('error', 'invalid_request');
        $this->flushHeaders();
        $tokens = $this->postJson(route('oauth.token', ['client_id' => 'query-ignored']), [
            'grant_type' => 'authorization_code',
            'client_id' => $public->client_id,
            'code' => $queryCode,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $queryVerifier,
        ])->assertOk();
        $accessToken = $tokens->json('access_token');
        self::assertIsString($accessToken);

        $this->flushHeaders();
        $this->postJson(route('oauth.revoke', ['token' => $accessToken]), [
            'client_id' => $public->client_id,
        ])->assertOk();
        $this->graphqlRequest($accessToken, '{ apiVersion }')->assertOk();
        $this->flushHeaders();
        $this->postJson(route('oauth.introspect', ['token' => $accessToken]), [
            'client_id' => $public->client_id,
        ])->assertOk()->assertJsonPath('active', false);
    }

    public function test_denial_and_failed_client_authentication_are_audited_without_secrets(): void
    {
        $user = $this->graphqlUser();
        $redirectUri = 'https://client.example/cb';
        $registration = app(OAuthClientService::class)->registerUserClient(
            $user,
            'Audit-Client',
            [$redirectUri],
            [GraphqlScope::CALENDARS_READ->value],
            OAuthClientService::AUTH_METHOD_BASIC,
        );
        $secret = $registration->plainSecret;
        self::assertIsString($secret);
        $verifier = $this->verifier();
        $logs = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$logs): void {
            $logs[] = serialize([$event->level, $event->message, $event->context]);
        });
        $this->flushHeaders();
        $deny = $this->actingAs($user)->post(route('oauth.authorize.approve'), [
            'response_type' => 'code',
            'client_id' => $registration->client->client_id,
            'redirect_uri' => $redirectUri,
            'scope' => 'calendars:read',
            'state' => 'deny-state',
            'code_challenge' => $this->challenge($verifier),
            'code_challenge_method' => 'S256',
            'decision' => 'deny',
        ]);
        $deny->assertStatus(302);
        $this->flushHeaders();
        $this->withHeaders(['Authorization' => 'Basic '.base64_encode($registration->client->client_id.':falsch')])
            ->postJson(route('oauth.token'), [
                'grant_type' => 'client_credentials',
            ])->assertStatus(401);

        $serialized = implode("\n", $logs);
        self::assertStringContainsString('oauth.authorization.failure', $serialized);
        self::assertStringContainsString('access_denied', $serialized);
        self::assertStringContainsString('client_authentication_failed', $serialized);
        self::assertStringNotContainsString($secret, $serialized);
        self::assertStringNotContainsString('falsch', $serialized);
        self::assertStringNotContainsString($verifier, $serialized);
    }

    public function test_user_grant_revocation_revokes_the_whole_token_family(): void
    {
        $user = $this->graphqlUser();
        $redirectUri = 'https://client.example/cb';
        $client = app(OAuthClientService::class)->registerUserClient(
            $user,
            'Grant-Revoke',
            [$redirectUri],
            [GraphqlScope::CALENDARS_READ->value],
        )->client;
        $verifier = $this->verifier();
        $code = $this->approvedCode($user, $client, $redirectUri, $verifier);
        $this->flushHeaders();
        $tokens = $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $verifier,
        ])->assertOk();
        $accessToken = $tokens->json('access_token');
        $refreshToken = $tokens->json('refresh_token');
        self::assertIsString($accessToken);
        self::assertIsString($refreshToken);
        $access = OAuthAccessToken::query()->where('token_hash', hash('sha256', $accessToken))->firstOrFail();
        $refresh = OAuthRefreshToken::query()->where('token_hash', hash('sha256', $refreshToken))->firstOrFail();
        $this->assertNotNull($access->family_id);
        self::assertSame($access->family_id, $refresh->family_id);

        $this->actingAs($user)
            ->delete(route('oauth.clients.revoke-grant', ['accessToken' => $access]))
            ->assertRedirect(route('oauth.clients.index'));
        self::assertNotNull($access->refresh()->revoked_at);
        self::assertNotNull($refresh->refresh()->revoked_at);
        $this->graphqlRequest($accessToken, '{ apiVersion }')->assertStatus(401);
        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'refresh_token',
            'client_id' => $client->client_id,
            'refresh_token' => $refreshToken,
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    }

    public function test_oauth_client_redirect_uri_and_secret_shape_are_consistent_and_null_safe(): void
    {
        $user = $this->graphqlUser();
        $clients = app(OAuthClientService::class);
        $public = $clients->registerUserClient(
            $user,
            'Shape-Public',
            ['https://client.example/cb'],
            [GraphqlScope::CALENDARS_READ->value],
        )->client;
        self::assertNull($public->secret_hash);
        self::assertSame(['https://client.example/cb'], $public->allowedRedirectUris());
        self::assertTrue($public->isUsable());
        $public->forceFill(['redirect_uris' => null])->save();
        $reloaded = $public->refresh();
        self::assertSame([], $reloaded->allowedRedirectUris());
        self::assertTrue($reloaded->isUsable());

        $confidentialRegistration = $clients->registerUserClient(
            $user,
            'Shape-Confidential',
            ['https://client.example/cb'],
            [GraphqlScope::CALENDARS_READ->value],
            OAuthClientService::AUTH_METHOD_BASIC,
        );
        self::assertIsString($confidentialRegistration->client->secret_hash);
        self::assertTrue($confidentialRegistration->client->isUsable());
        $confidentialRegistration->client->forceFill(['secret_hash' => null])->save();
        self::assertFalse($confidentialRegistration->client->refresh()->isUsable());
        $reloaded->forceFill(['secret_hash' => str_repeat('a', 64)])->save();
        self::assertFalse($reloaded->refresh()->isUsable());

        $confidentialRegistration->client->forceFill(['token_endpoint_auth_method' => 'client_secret_jwt'])->save();
        self::assertFalse($confidentialRegistration->client->refresh()->isUsable());

        $corrupt = new OAuthClient([
            'client_id' => 'ppc_corrupt',
            'name' => 'Kaputt',
            'token_endpoint_auth_method' => 'none',
            'grant_types' => null,
            'redirect_uris' => null,
            'scopes' => null,
            'active' => true,
        ]);
        self::assertSame([], $corrupt->allowedGrantTypes());
        self::assertSame([], $corrupt->allowedScopes());
        self::assertSame([], $corrupt->allowedRedirectUris());
        self::assertFalse($corrupt->allowsGrantType(OAuthClientService::GRANT_AUTHORIZATION_CODE));
        self::assertFalse($corrupt->isUsable());
    }

    public function test_revoking_access_token_ignores_hint_and_revokes_family_and_download_grants(): void
    {
        $user = $this->graphqlUser();
        $redirectUri = 'https://client.example/cb';
        $client = app(OAuthClientService::class)->registerUserClient(
            $user,
            'Hint-Revoke',
            [$redirectUri],
            [GraphqlScope::CALENDARS_READ->value, GraphqlScope::DOCUMENTS_READ->value],
        )->client;
        $verifier = $this->verifier();
        $code = $this->approvedCode($user, $client, $redirectUri, $verifier);
        $this->flushHeaders();
        $tokens = $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $verifier,
        ])->assertOk();
        $accessToken = $tokens->json('access_token');
        $refreshToken = $tokens->json('refresh_token');
        self::assertIsString($accessToken);
        self::assertIsString($refreshToken);
        $access = OAuthAccessToken::query()->where('token_hash', hash('sha256', $accessToken))->firstOrFail();
        $refresh = OAuthRefreshToken::query()->where('token_hash', hash('sha256', $refreshToken))->firstOrFail();
        $artifact = $this->documentArtifact('Widerruf-Inhalt', [], null, null, $user->id);
        $grant = GraphqlDocumentDownloadGrant::query()->create([
            'token_hash' => hash('sha256', 'revoke-hint-grant'),
            'document_artifact_id' => $artifact->id,
            'auth_context_hash' => str_repeat('a', 64),
            'auth_token_type' => 'oauth_access',
            'auth_token_id' => $access->id,
            'user_id' => $user->id,
            'oauth_client_id' => $client->id,
            'expires_at' => now()->addMinutes(5),
        ]);

        $this->flushHeaders();
        $this->postJson(route('oauth.revoke'), [
            'client_id' => $client->client_id,
            'token' => $accessToken,
            'token_type_hint' => 'refresh_token',
        ])->assertOk();
        self::assertNotNull($access->refresh()->revoked_at);
        self::assertNotNull($refresh->refresh()->revoked_at);
        self::assertNotNull($grant->refresh()->revoked_at);
        $this->graphqlRequest($accessToken, '{ apiVersion }')->assertStatus(401);
        $this->flushHeaders();
        $this->postJson(route('oauth.introspect'), [
            'client_id' => $client->client_id,
            'token' => $accessToken,
        ])->assertOk()->assertJsonPath('active', false);
        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'refresh_token',
            'client_id' => $client->client_id,
            'refresh_token' => $refreshToken,
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        $secondVerifier = $this->verifier();
        $secondCode = $this->approvedCode($user, $client, $redirectUri, $secondVerifier);
        $this->flushHeaders();
        $secondTokens = $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $secondCode,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $secondVerifier,
        ])->assertOk();
        $secondAccess = $secondTokens->json('access_token');
        $secondRefresh = $secondTokens->json('refresh_token');
        self::assertIsString($secondAccess);
        self::assertIsString($secondRefresh);
        $this->flushHeaders();
        $this->postJson(route('oauth.revoke'), [
            'client_id' => $client->client_id,
            'token' => $secondRefresh,
            'token_type_hint' => 'access_token',
        ])->assertOk();
        $this->graphqlRequest($secondAccess, '{ apiVersion }')->assertStatus(401);
        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'refresh_token',
            'client_id' => $client->client_id,
            'refresh_token' => $secondRefresh,
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    }

    public function test_recovery_gate_blocks_oauth_tokens_codes_refresh_and_introspection(): void
    {
        $user = $this->graphqlUser();
        $redirectUri = 'https://client.example/cb';
        $client = app(OAuthClientService::class)->registerUserClient(
            $user,
            'Recovery-Gate',
            [$redirectUri],
            [GraphqlScope::CALENDARS_READ->value],
        )->client;
        $verifier = $this->verifier();
        $code = $this->approvedCode($user, $client, $redirectUri, $verifier);
        $this->flushHeaders();
        $tokens = $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $verifier,
        ])->assertOk();
        $accessToken = $tokens->json('access_token');
        $refreshToken = $tokens->json('refresh_token');
        self::assertIsString($accessToken);
        self::assertIsString($refreshToken);
        $pendingVerifier = $this->verifier();
        $pendingCode = $this->approvedCode($user, $client, $redirectUri, $pendingVerifier);

        $user->forceFill(['two_factor_recovery_required_at' => now()])->save();
        $this->graphqlRequest($accessToken, '{ apiVersion }')->assertStatus(401);
        $this->flushHeaders();
        $this->postJson(route('oauth.introspect'), [
            'client_id' => $client->client_id,
            'token' => $accessToken,
        ])->assertOk()->assertJsonPath('active', false);
        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'refresh_token',
            'client_id' => $client->client_id,
            'refresh_token' => $refreshToken,
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $this->flushHeaders();
        $this->postJson(route('oauth.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->client_id,
            'code' => $pendingCode,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $pendingVerifier,
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        try {
            app(OAuthAuthorizationService::class)->issueCode(
                new AuthorizationRequestData(
                    client: $client,
                    redirectUri: $redirectUri,
                    scopes: [GraphqlScope::CALENDARS_READ->value],
                    state: 'recovery-state',
                    codeChallenge: $this->challenge($this->verifier()),
                    codeChallengeMethod: 'S256',
                ),
                $user,
            );
            self::fail('Recovery-gated account durfte keinen Autorisierungscode erhalten.');
        } catch (OAuthError $error) {
            self::assertSame('access_denied', $error->error);
        }
    }

    /**
     * Bestätigt eine Autorisierungsanfrage und liefert den ausgegebenen Code.
     */
    private function approvedCode(
        User $user,
        OAuthClient $client,
        string $redirectUri,
        string $verifier,
    ): string {
        $params = [
            'response_type' => 'code',
            'client_id' => $client->client_id,
            'redirect_uri' => $redirectUri,
            'scope' => implode(' ', $client->allowedScopes()),
            'state' => 'state-test',
            'code_challenge' => $this->challenge($verifier),
            'code_challenge_method' => 'S256',
            'decision' => 'approve',
        ];
        $this->flushHeaders();
        $response = $this->actingAs($user)->post(route('oauth.authorize.approve'), $params);
        $response->assertStatus(302);
        $location = (string) $response->headers->get('Location');
        $query = parse_url($location, PHP_URL_QUERY);
        self::assertIsString($query);
        $parsed = [];
        parse_str($query, $parsed);
        self::assertArrayHasKey('code', $parsed);
        $code = $parsed['code'] ?? null;
        self::assertIsString($code);

        return $code;
    }

    /**
     * Erzeugt einen zufälligen PKCE-Verifier.
     */
    private function verifier(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
    }

    /**
     * Berechnet die S256-Code-Challenge zu einem Verifier.
     */
    private function challenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }
}
