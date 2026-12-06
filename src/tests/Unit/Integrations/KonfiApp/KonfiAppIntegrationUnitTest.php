<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace Tests\Unit\Integrations\KonfiApp;

use App\Integrations\KonfiApp\KonfiAppIntegration;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\RequestInterface;
use ReflectionProperty;
use Tests\TestCase;

class KonfiAppIntegrationUnitTest extends TestCase
{
    public function test_api_client_uses_ipv4_for_container_networking(): void
    {
        $integration = new KonfiAppIntegration('test-token');
        /** @var Client $client HTTP client configured by the integration constructor. */
        $client = (new ReflectionProperty(KonfiAppIntegration::class, 'client'))->getValue($integration);
        /** @var array<string, mixed> $config Guzzle client configuration. */
        $config = (new ReflectionProperty(Client::class, 'config'))->getValue($client);

        $this->assertSame('v4', $config['force_ip_resolve']);
    }

    public function test_event_types_are_cached_after_a_successful_request(): void
    {
        Cache::setDefaultDriver('array');
        $history = [];
        $handler = new MockHandler([
            new Response(200, [], (string) json_encode(['data' => ['veranstaltungen' => [['id' => 7]]]])),
        ]);
        $stack = HandlerStack::create($handler);
        $stack->push(Middleware::history($history));
        $integration = new KonfiAppIntegration('cache-token');
        $integration->setClient(new Client(['handler' => $stack]));

        $first = $integration->listEventTypes();
        $second = $integration->listEventTypes();

        /** @var list<array{request: RequestInterface}> $recordedHistory Recorded HTTP transactions. */
        $recordedHistory = $history;
        $this->assertJsonStringEqualsJsonString($first->toJson(), $second->toJson());
        $this->assertCount(1, $recordedHistory);
    }

    public function test_stale_event_types_are_used_when_the_api_is_unavailable(): void
    {
        $token = 'stale-token';
        Cache::put(
            'konfiapp-event-types-'.hash('sha256', $token).':stale',
            [['id' => 9]],
            3600
        );
        $integration = $this->integrationWithHandler($token, new MockHandler([
            new Response(503),
        ]));

        $eventTypes = $integration->listEventTypes();

        $this->assertSame([['id' => 9]], $eventTypes->toArray());
    }

    public function test_unavailable_event_types_return_an_empty_collection_without_logging_the_token(): void
    {
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => $message === 'KonfiApp: Anfrage fehlgeschlagen'
                && ! isset($context['token'])
                && ! isset($context['request'])
            );
        $integration = $this->integrationWithHandler('secret-token', new MockHandler([
            new Response(503),
        ]));

        $eventTypes = $integration->listEventTypes();

        $this->assertTrue($eventTypes->isEmpty());
    }

    public function test_qr_codes_are_read_from_the_detail_response_for_the_requested_event_type(): void
    {
        $history = [];
        $handler = new MockHandler([
            new Response(200, [], (string) json_encode([
                'status' => 200,
                'shortcode' => 'ok',
                'detail' => [['code' => 'actual-code']],
            ])),
        ]);
        $stack = HandlerStack::create($handler);
        $stack->push(Middleware::history($history));
        $integration = new KonfiAppIntegration('qr-token');
        $integration->setClient(new Client(['handler' => $stack]));

        $qrCodes = $integration->listQRCodes(37578);

        $this->assertCount(1, $qrCodes);
        $this->assertJsonStringEqualsJsonString(
            (string) json_encode([['code' => 'actual-code']]),
            $qrCodes->toJson()
        );
        /** @var list<array{request: RequestInterface}> $recordedHistory Recorded HTTP transactions. */
        $recordedHistory = $history;
        $request = $recordedHistory[0]['request'];
        $this->assertSame(
            'veranstaltungID=37578',
            $request->getUri()->getQuery()
        );
    }

    public function test_qr_code_is_deleted_by_its_numeric_id_from_the_code_list(): void
    {
        $history = [];
        $handler = new MockHandler([
            new Response(200, [], (string) json_encode([
                'status' => 'ok',
                'detail' => [
                    ['id' => 42, 'code' => 'other-code'],
                    ['id' => 99, 'code' => 'target-code'],
                ],
            ])),
            new Response(200, [], (string) json_encode([
                'status' => 'ok',
                'data' => 'qr_code_deleted',
            ])),
        ]);
        $stack = HandlerStack::create($handler);
        $stack->push(Middleware::history($history));
        $integration = new KonfiAppIntegration('delete-token');
        $integration->setClient(new Client(['handler' => $stack]));

        $integration->deleteQRCodeByCode('target-code', 37578);

        /** @var list<array{request: RequestInterface}> $recordedHistory Recorded HTTP transactions. */
        $recordedHistory = $history;
        $this->assertCount(2, $recordedHistory);
        $listUri = (string) $recordedHistory[0]['request']->getUri();
        $this->assertStringContainsString('verwaltung/veranstaltungen/qr/list/', $listUri);
        $this->assertStringContainsString('veranstaltungID=37578', $listUri);
        $deleteUri = (string) $recordedHistory[1]['request']->getUri();
        $this->assertStringContainsString('verwaltung/veranstaltungen/qr/delete/', $deleteUri);
        $this->assertSame('POST', $recordedHistory[1]['request']->getMethod());
        /** @var array{id: string} $deletePayload JSON payload sent to the delete endpoint. */
        $deletePayload = json_decode((string) $recordedHistory[1]['request']->getBody(), true);
        $this->assertSame('99', $deletePayload['id']);
    }

    /**
     * Build an integration with a deterministic HTTP handler.
     */
    private function integrationWithHandler(string $token, MockHandler $handler): KonfiAppIntegration
    {
        $integration = new KonfiAppIntegration($token);
        $integration->setClient(new Client(['handler' => HandlerStack::create($handler)]));

        return $integration;
    }
}
