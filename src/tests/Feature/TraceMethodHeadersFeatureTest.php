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

use App\Http\Middleware\ForceDomain;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Tests\TestCase;

/**
 * Prüft, dass HTTP TRACE nicht an die Anwendung durchgereicht wird.
 */
final class TraceMethodHeadersFeatureTest extends TestCase
{
    /**
     * TRACE wird mit 405 und einer Allow-Angabe abgewiesen.
     */
    public function test_trace_method_is_rejected_with_method_not_allowed(): void
    {
        config()->set('security.block_trace_methods', true);

        /** @var ForceDomain $middleware */
        $middleware = app(ForceDomain::class);

        try {
            $middleware->handle(
                Request::create('/login', 'TRACE'),
                static function (Request $request): Response {
                    self::assertSame('TRACE', $request->getMethod());

                    return new Response('should not run');
                }
            );
            self::fail('TRACE wurde nicht abgewiesen.');
        } catch (MethodNotAllowedHttpException $exception) {
            self::assertSame(405, $exception->getStatusCode());
            $allow = $exception->getHeaders()['Allow'] ?? null;
            self::assertIsString($allow);
            $allowedMethods = array_map('trim', explode(',', $allow));
            self::assertContains('GET', $allowedMethods);
            self::assertContains('OPTIONS', $allowedMethods);
        }
    }

    /**
     * GET-Anfragen bleiben unabhängig von der TRACE-Sperre möglich.
     */
    public function test_get_method_is_not_affected(): void
    {
        config()->set('security.block_trace_methods', true);

        /** @var ForceDomain $middleware */
        $middleware = app(ForceDomain::class);
        $response = $middleware->handle(
            Request::create('/login', 'GET'),
            static function (Request $request): Response {
                self::assertSame('GET', $request->getMethod());

                return new Response('ok');
            }
        );

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(200, $response->getStatusCode());
    }

    /**
     * Die Konfiguration kann die TRACE-Sperre gezielt aufheben.
     */
    public function test_trace_block_can_be_disabled_by_configuration(): void
    {
        config()->set('security.block_trace_methods', false);

        /** @var ForceDomain $middleware */
        $middleware = app(ForceDomain::class);
        $response = $middleware->handle(
            Request::create('/login', 'TRACE'),
            static function (Request $request): Response {
                self::assertSame('TRACE', $request->getMethod());

                return new Response('ok');
            }
        );

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(200, $response->getStatusCode());
    }
}
