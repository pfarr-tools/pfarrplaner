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
use App\GraphQL\Auth\GraphqlExecutionGuard;
use App\GraphQL\Auth\GraphqlRequestContext;
use App\GraphQL\Auth\GraphqlScope;
use App\GraphQL\Auth\GraphqlTokenAuthenticator;
use App\GraphQL\Auth\OAuthAuthorizationService;
use App\GraphQL\Auth\OAuthClientService;
use App\GraphQL\Auth\OAuthTokenService;
use App\GraphQL\GraphqlQueryProcessor;
use App\GraphQL\Support\GraphqlIdCodec;
use App\Models\Places\City;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Tests\Support\GraphqlApiTestHelpers;
use Tests\TestCase;

/**
 * Prüft Lastgrenzen, Ratenlimits, Fehlerabschirmung und Audit ohne vertrauliche Inhalte.
 */
final class GraphqlLimitsSecurityFeatureTest extends TestCase
{
    use GraphqlApiTestHelpers;
    use RefreshDatabase;

    public function test_depth_complexity_alias_operation_and_payload_limits_are_enforced(): void
    {
        $user = $this->graphqlUser();
        $token = $this->graphqlPersonalToken($user, [
            GraphqlScope::CALENDARS_READ,
            GraphqlScope::ORGANIZATIONS_READ,
        ]);

        config(['graphql.limits.max_query_depth' => 1]);
        $this->graphqlRequest($token, '{ calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z", first: 1) { nodes { participants { person { displayName } } } } }')
            ->assertStatus(400)
            ->assertJsonPath('errors.0.extensions.code', 'QUERY_DEPTH_EXCEEDED');
        config(['graphql.limits.max_query_depth' => 8]);

        config(['graphql.limits.max_query_complexity' => 2]);
        $this->graphqlRequest(
            $token,
            '{ calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z", first: 10) { nodes { id } } }',
        )->assertStatus(400)
            ->assertJsonPath('errors.0.extensions.code', 'QUERY_COMPLEXITY_EXCEEDED');
        config(['graphql.limits.max_query_complexity' => 2500]);

        config(['graphql.limits.max_aliases' => 2]);
        $this->graphqlRequest($token, '{ a: apiVersion b: apiVersion c: apiVersion }')
            ->assertStatus(400)
            ->assertJsonPath('errors.0.extensions.code', 'QUERY_LIMIT_EXCEEDED');
        config(['graphql.limits.max_aliases' => 40]);

        config(['graphql.limits.max_operations' => 1]);
        $this->graphqlRequest($token, 'query A { apiVersion } query B { apiVersion }')
            ->assertStatus(400)
            ->assertJsonPath('errors.0.extensions.code', 'QUERY_LIMIT_EXCEEDED');
        config(['graphql.limits.max_operations' => 3]);

        config(['graphql.limits.max_payload_bytes' => 10]);
        $this->graphqlRequest($token, '{ apiVersion }')
            ->assertStatus(413)
            ->assertJsonPath('errors.0.extensions.code', 'PAYLOAD_TOO_LARGE');
        config(['graphql.limits.max_payload_bytes' => 32768]);
    }

    public function test_cost_based_rate_limit_is_per_client_and_identity(): void
    {
        $userA = $this->graphqlUser();
        $userB = $this->graphqlUser();
        $tokenA = $this->graphqlPersonalToken($userA, [GraphqlScope::CALENDARS_READ]);
        $tokenB = $this->graphqlPersonalToken($userB, [GraphqlScope::CALENDARS_READ]);
        config(['graphql.limits.rate_limit_max_cost' => 1]);

        $this->graphqlRequest($tokenA, '{ apiVersion }')->assertOk();
        $limited = $this->graphqlRequest($tokenA, '{ apiVersion }')
            ->assertStatus(429)
            ->assertJsonPath('errors.0.extensions.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '1')
            ->assertHeader('X-RateLimit-Remaining', '0');
        self::assertNotEmpty($limited->headers->get('Retry-After'));

        $this->graphqlRequest($tokenB, '{ apiVersion }')->assertOk();
    }

    public function test_rate_limit_budget_is_shared_across_tokens_and_refreshes_of_the_same_identity(): void
    {
        $userA = $this->graphqlUser();
        $userB = $this->graphqlUser();
        $tokenA1 = $this->graphqlPersonalToken($userA, [GraphqlScope::CALENDARS_READ]);
        $tokenA2 = $this->graphqlPersonalToken($userA, [GraphqlScope::SERVICES_READ]);
        $tokenB = $this->graphqlPersonalToken($userB, [GraphqlScope::CALENDARS_READ]);
        config(['graphql.limits.rate_limit_max_cost' => 1]);

        $this->graphqlRequest($tokenA1, '{ apiVersion }')->assertOk();
        $this->graphqlRequest($tokenA2, '{ apiVersion }')
            ->assertStatus(429)
            ->assertJsonPath('errors.0.extensions.code', 'RATE_LIMITED');
        $this->graphqlRequest($tokenB, '{ apiVersion }')->assertOk();

        $redirectUri = 'https://client.example/cb';
        $userOAuth = $this->graphqlUser();
        $client = app(OAuthClientService::class)->registerUserClient(
            $userOAuth,
            'Rate-Client',
            [$redirectUri],
            [GraphqlScope::CALENDARS_READ->value],
        )->client;
        $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $code = app(OAuthAuthorizationService::class)->issueCode(
            new AuthorizationRequestData(
                client: $client,
                redirectUri: $redirectUri,
                scopes: [GraphqlScope::CALENDARS_READ->value],
                state: 'rate-state',
                codeChallenge: $challenge,
                codeChallengeMethod: 'S256',
            ),
            $userOAuth,
        );
        $tokens = app(OAuthTokenService::class)->exchangeAuthorizationCode(
            $client->client_id,
            null,
            $code,
            $redirectUri,
            $verifier,
            OAuthClientService::AUTH_METHOD_NONE,
        );
        $this->graphqlRequest($tokens->accessToken, '{ apiVersion }')->assertOk();
        self::assertIsString($tokens->refreshToken);
        $refreshed = app(OAuthTokenService::class)->refresh(
            $client->client_id,
            null,
            $tokens->refreshToken,
            null,
            OAuthClientService::AUTH_METHOD_NONE,
        );
        $this->graphqlRequest($refreshed->accessToken, '{ apiVersion }')
            ->assertStatus(429)
            ->assertJsonPath('errors.0.extensions.code', 'RATE_LIMITED');
    }

    public function test_raw_payload_limit_rejects_large_variables_and_malformed_json_is_audited(): void
    {
        $user = $this->graphqlUser();
        $token = $this->graphqlPersonalToken($user, [GraphqlScope::CALENDARS_READ]);
        $logs = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$logs): void {
            $logs[] = serialize([$event->level, $event->message, $event->context]);
        });

        $largeValue = str_repeat('a', 40000);
        $this->graphqlRequest($token, 'query($unused: String) { apiVersion }', ['unused' => $largeValue])
            ->assertStatus(413)
            ->assertJsonPath('errors.0.extensions.code', 'PAYLOAD_TOO_LARGE');

        $this->flushHeaders();
        $this->call(
            'POST',
            route('graphql.v1'),
            [],
            [],
            [],
            [
                'HTTP_AUTHORIZATION' => 'Bearer '.$token,
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            '{"query":',
        )->assertStatus(400)
            ->assertJsonPath('errors.0.extensions.code', 'INVALID_REQUEST');

        $serializedLogs = implode("\n", $logs);
        self::assertStringContainsString('api.graphql.query.rejected', $serializedLogs);
        self::assertStringContainsString('payload_too_large', $serializedLogs);
        self::assertStringContainsString('invalid_json', $serializedLogs);
        self::assertStringNotContainsString($largeValue, $serializedLogs);
        self::assertStringNotContainsString('{"query"', $serializedLogs);
    }

    public function test_execution_time_guard_aborts_a_query(): void
    {
        $user = $this->graphqlUser();
        $token = $this->graphqlPersonalToken($user, [GraphqlScope::CALENDARS_READ]);
        $auth = app(GraphqlTokenAuthenticator::class)->authenticate($token);
        self::assertNotNull($auth);
        config(['graphql.limits.max_execution_seconds' => 1]);
        $guard = new GraphqlExecutionGuard((int) hrtime(true) - 2_000_000_000);
        $context = new GraphqlRequestContext($auth, $guard);

        $result = app(GraphqlQueryProcessor::class)->process('{ apiVersion }', null, null, $context);
        self::assertSame(200, $result->status);
        $errors = $result->body['errors'] ?? null;
        self::assertIsArray($errors);
        $firstError = $errors[0] ?? null;
        self::assertIsArray($firstError);
        $extensions = $firstError['extensions'] ?? null;
        self::assertIsArray($extensions);
        self::assertSame('QUERY_TIMEOUT', $extensions['code'] ?? null);
    }

    public function test_internal_errors_do_not_leak_details_query_content_or_tokens(): void
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id]);
        $token = $this->graphqlPersonalToken($user, [GraphqlScope::SERVICES_READ]);
        $service = $this->quietService([
            'city_id' => $city->id,
            'title' => 'Fehlerfall',
            'date' => null,
            'time' => '10:00',
            'event_class' => 'service',
        ]);
        $this->calendarEntry([$city->id], CalendarEntryVisibility::PUBLIC, [
            'source_type' => 'service',
            'source_id' => $this->keyString($service->getKey()),
            'title' => 'Fehlerfall',
        ]);
        $serviceId = GraphqlIdCodec::encode('service', $this->keyString($service->getKey()));

        $logs = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$logs): void {
            $logs[] = serialize([$event->level, $event->message, $event->context]);
        });
        $query = 'query VertraulicherAlias { secretServiceAlias: service(id: "'.$serviceId.'") { date } }';
        $response = $this->graphqlRequest($token, $query)->assertOk();
        $errors = $response->json('errors');
        self::assertIsArray($errors);
        $firstError = $errors[0] ?? null;
        self::assertIsArray($firstError);
        self::assertSame('Interner Serverfehler.', $firstError['message'] ?? null);
        $extensions = $firstError['extensions'] ?? null;
        self::assertIsArray($extensions);
        self::assertSame('INTERNAL_ERROR', $extensions['code'] ?? null);
        $serializedResponse = (string) $response->getContent();
        self::assertStringNotContainsString('Gottesdienst hat kein Datum', $serializedResponse);
        self::assertStringNotContainsString('LogicException', $serializedResponse);

        $serializedLogs = implode("\n", $logs);
        self::assertStringContainsString('api.graphql.query.rejected', $serializedLogs);
        self::assertStringNotContainsString($token, $serializedLogs);
        self::assertStringNotContainsString('VertraulicherAlias', $serializedLogs);
        self::assertStringNotContainsString('secretServiceAlias', $serializedLogs);
        self::assertStringNotContainsString($serviceId, $serializedLogs);
        self::assertStringNotContainsString('Gottesdienst hat kein Datum', $serializedLogs);
    }

    public function test_method_and_request_shape_validation(): void
    {
        $user = $this->graphqlUser();
        $token = $this->graphqlPersonalToken($user, [GraphqlScope::CALENDARS_READ]);
        $this->flushHeaders();
        $this->withToken($token)->get(route('graphql.v1'))
            ->assertStatus(405)
            ->assertJsonPath('errors.0.extensions.code', 'METHOD_NOT_ALLOWED');
        $this->flushHeaders();
        $this->withToken($token)->putJson(route('graphql.v1'), [])
            ->assertStatus(405)
            ->assertJsonPath('errors.0.extensions.code', 'METHOD_NOT_ALLOWED');
        $this->flushHeaders();
        $this->withToken($token)->postJson(route('graphql.v1'), [])->assertStatus(400)
            ->assertJsonPath('errors.0.extensions.code', 'INVALID_REQUEST');
    }

    public function test_unauthenticated_and_invalid_request_limits_bound_audit_warnings(): void
    {
        config([
            'graphql.limits.rate_limit_unauthenticated_max' => 2,
            'graphql.limits.rate_limit_invalid_request_max' => 2,
        ]);
        $authLogs = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$authLogs): void {
            if ($event->message === 'api.graphql.auth.failure') {
                $authLogs[] = $event;
            }
        });
        $this->graphqlRequest('ungueltiger-token', '{ apiVersion }')->assertStatus(401);
        $this->graphqlRequest('ungueltiger-token', '{ apiVersion }')->assertStatus(401);
        $limitedAuth = $this->graphqlRequest('ungueltiger-token', '{ apiVersion }')
            ->assertStatus(429)
            ->assertJsonPath('errors.0.extensions.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '2')
            ->assertHeader('X-RateLimit-Remaining', '0');
        self::assertNotEmpty($limitedAuth->headers->get('Retry-After'));
        self::assertCount(2, $authLogs);

        $user = $this->graphqlUser();
        $token = $this->graphqlPersonalToken($user, [GraphqlScope::CALENDARS_READ]);
        $invalidLogs = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$invalidLogs): void {
            if ($event->message === 'api.graphql.query.rejected'
                && ($event->context['reason'] ?? null) === 'invalid_request') {
                $invalidLogs[] = $event;
            }
        });
        $this->graphqlRequest($token, '')->assertStatus(400)
            ->assertJsonPath('errors.0.extensions.code', 'INVALID_REQUEST');
        $this->graphqlRequest($token, '')->assertStatus(400)
            ->assertJsonPath('errors.0.extensions.code', 'INVALID_REQUEST');
        $limitedInvalid = $this->graphqlRequest($token, '')
            ->assertStatus(429)
            ->assertJsonPath('errors.0.extensions.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '2')
            ->assertHeader('X-RateLimit-Remaining', '0');
        self::assertNotEmpty($limitedInvalid->headers->get('Retry-After'));
        self::assertCount(2, $invalidLogs);
    }

    public function test_parse_validation_complexity_and_payload_errors_are_limited_and_bounded(): void
    {
        config(['graphql.limits.rate_limit_invalid_request_max' => 2]);

        $parseLogs = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$parseLogs): void {
            if ($event->message === 'api.graphql.query.rejected'
                && ($event->context['reason'] ?? null) === 'parse_error') {
                $parseLogs[] = $event;
            }
        });
        $parseToken = $this->graphqlPersonalToken($this->graphqlUser(), [GraphqlScope::CALENDARS_READ]);
        $this->graphqlRequest($parseToken, '{')->assertStatus(400)
            ->assertJsonPath('errors.0.extensions.code', 'GRAPHQL_PARSE_FAILED');
        $this->graphqlRequest($parseToken, '{')->assertStatus(400)
            ->assertJsonPath('errors.0.extensions.code', 'GRAPHQL_PARSE_FAILED');
        $limitedParse = $this->graphqlRequest($parseToken, '{')
            ->assertStatus(429)
            ->assertJsonPath('errors.0.extensions.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '2')
            ->assertHeader('X-RateLimit-Remaining', '0');
        self::assertNotEmpty($limitedParse->headers->get('Retry-After'));
        self::assertCount(2, $parseLogs);

        $validationLogs = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$validationLogs): void {
            if ($event->message === 'api.graphql.query.rejected'
                && ($event->context['reason'] ?? null) === 'validation_failed') {
                $validationLogs[] = $event;
            }
        });
        $validationToken = $this->graphqlPersonalToken($this->graphqlUser(), [GraphqlScope::CALENDARS_READ]);
        $this->graphqlRequest($validationToken, '{ unbekanntesFeld }')->assertStatus(400)
            ->assertJsonPath('errors.0.extensions.code', 'GRAPHQL_VALIDATION_FAILED');
        $this->graphqlRequest($validationToken, '{ unbekanntesFeld }')->assertStatus(400)
            ->assertJsonPath('errors.0.extensions.code', 'GRAPHQL_VALIDATION_FAILED');
        $this->graphqlRequest($validationToken, '{ unbekanntesFeld }')
            ->assertStatus(429)
            ->assertJsonPath('errors.0.extensions.code', 'RATE_LIMITED');
        self::assertCount(2, $validationLogs);

        $complexityLogs = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$complexityLogs): void {
            if ($event->message === 'api.graphql.query.rejected'
                && ($event->context['reason'] ?? null) === 'query_complexity_exceeded') {
                $complexityLogs[] = $event;
            }
        });
        config(['graphql.limits.max_query_complexity' => 1]);
        $complexityToken = $this->graphqlPersonalToken($this->graphqlUser(), [GraphqlScope::CALENDARS_READ]);
        $complexQuery = '{ calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") { nodes { id title } } }';
        $this->graphqlRequest($complexityToken, $complexQuery)->assertStatus(400)
            ->assertJsonPath('errors.0.extensions.code', 'QUERY_COMPLEXITY_EXCEEDED');
        $this->graphqlRequest($complexityToken, $complexQuery)->assertStatus(400)
            ->assertJsonPath('errors.0.extensions.code', 'QUERY_COMPLEXITY_EXCEEDED');
        $this->graphqlRequest($complexityToken, $complexQuery)
            ->assertStatus(429)
            ->assertJsonPath('errors.0.extensions.code', 'RATE_LIMITED');
        self::assertCount(2, $complexityLogs);
        config(['graphql.limits.max_query_complexity' => 2500]);

        $payloadLogs = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$payloadLogs): void {
            if ($event->message === 'api.graphql.query.rejected'
                && ($event->context['reason'] ?? null) === 'payload_too_large') {
                $payloadLogs[] = $event;
            }
        });
        $payloadToken = $this->graphqlPersonalToken($this->graphqlUser(), [GraphqlScope::CALENDARS_READ]);
        $auth = app(GraphqlTokenAuthenticator::class)->authenticate($payloadToken);
        self::assertNotNull($auth);
        config(['graphql.limits.max_payload_bytes' => 10]);
        $processor = app(GraphqlQueryProcessor::class);
        $context = new GraphqlRequestContext($auth, new GraphqlExecutionGuard, '192.0.2.10');
        self::assertSame(413, $processor->process('{ apiVersion }', null, null, $context)->status);
        self::assertSame(413, $processor->process('{ apiVersion }', null, null, $context)->status);
        self::assertSame(429, $processor->process('{ apiVersion }', null, null, $context)->status);
        self::assertCount(2, $payloadLogs);
        config(['graphql.limits.max_payload_bytes' => 32768]);
    }
}
