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
use App\GraphQL\Auth\GraphqlExecutionGuard;
use App\GraphQL\Auth\GraphqlRequestContext;
use App\GraphQL\Auth\GraphqlScope;
use App\GraphQL\Auth\GraphqlTokenAuthenticator;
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
        $this->withToken($token)->get(route('graphql.v1'))->assertStatus(405);
        $this->flushHeaders();
        $this->withToken($token)->postJson(route('graphql.v1'), [])->assertStatus(400)
            ->assertJsonPath('errors.0.extensions.code', 'INVALID_REQUEST');
    }
}
