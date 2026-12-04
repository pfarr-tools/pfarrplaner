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
use Tests\TestCase;

/**
 * Prüft die global gesetzten Referrer-, HSTS- und CORS-Header.
 */
final class SecurityHeadersFeatureTest extends TestCase
{
    /**
     * Jede Antwort erhält die globale Referrer-Policy, außer sie setzt selbst eine.
     */
    public function test_global_referrer_policy_is_applied_without_overriding_explicit_values(): void
    {
        $response = $this->dispatch(new Request, new Response('ok', Response::HTTP_OK));

        self::assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));

        $sensitive = $this->dispatch(
            new Request,
            new Response('ok', Response::HTTP_OK, ['Referrer-Policy' => 'no-referrer'])
        );

        self::assertSame('no-referrer', $sensitive->headers->get('Referrer-Policy'));
    }

    /**
     * Eine ungültig konfigurierte Referrer-Policy fällt auf den sicheren Standard zurück.
     */
    public function test_invalid_referrer_policy_falls_back_to_safe_default(): void
    {
        config()->set('security.referrer_policy', 'ungueltig');

        $response = $this->dispatch(new Request, new Response('ok', Response::HTTP_OK));

        self::assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
    }

    /**
     * HSTS wird nur auf HTTPS-Antworten und mit includeSubDomains ausgeliefert.
     */
    public function test_hsts_is_https_only_and_includes_subdomains(): void
    {
        config()->set('security.hsts.enabled', true);
        config()->set('security.hsts.max_age', 31536000);
        config()->set('security.hsts.include_subdomains', true);
        config()->set('security.hsts.preload', false);

        $http = $this->dispatch(Request::create('http://app.example.org/login'), new Response('ok'));
        self::assertNull($http->headers->get('Strict-Transport-Security'));

        $https = $this->dispatch(Request::create('https://app.example.org/login'), new Response('ok'));
        self::assertSame('max-age=31536000; includeSubDomains', $https->headers->get('Strict-Transport-Security'));
    }

    /**
     * HSTS-Lebensdauer, Preload und includeSubDomains sind konfigurierbar.
     */
    public function test_hsts_directives_are_configurable(): void
    {
        config()->set('security.hsts.enabled', true);
        config()->set('security.hsts.max_age', 600);
        config()->set('security.hsts.include_subdomains', false);
        config()->set('security.hsts.preload', true);

        $https = $this->dispatch(Request::create('https://app.example.org/login'), new Response('ok'));
        self::assertSame('max-age=600; preload', $https->headers->get('Strict-Transport-Security'));

        config()->set('security.hsts.enabled', false);
        $disabled = $this->dispatch(Request::create('https://app.example.org/login'), new Response('ok'));
        self::assertNull($disabled->headers->get('Strict-Transport-Security'));
    }

    /**
     * Ein wildcard CORS-Header wird ohne Allowlist-Treffer entfernt.
     */
    public function test_wildcard_cors_header_is_removed_for_unknown_origin(): void
    {
        config()->set('cors.allowed_origins', ['https://allowed.example.org']);

        $request = Request::create('/api/service/byUser', 'GET', [], [], [], [
            'HTTP_ORIGIN' => 'https://evil.example.org',
        ]);
        $response = $this->dispatch(
            $request,
            new Response('ok', Response::HTTP_OK, [
                'Access-Control-Allow-Origin' => '*',
                'Access-Control-Allow-Credentials' => 'true',
            ])
        );

        self::assertNull($response->headers->get('Access-Control-Allow-Origin'));
        self::assertNull($response->headers->get('Access-Control-Allow-Credentials'));
    }

    /**
     * Ein wildcard CORS-Header wird für eine erlaubte Origin auf diese Origin begrenzt.
     */
    public function test_wildcard_cors_header_is_replaced_by_allowed_origin(): void
    {
        config()->set('cors.allowed_origins', ['https://allowed.example.org']);

        $request = Request::create('/api/service/byUser', 'GET', [], [], [], [
            'HTTP_ORIGIN' => 'https://allowed.example.org',
        ]);
        $response = $this->dispatch(
            $request,
            new Response('ok', Response::HTTP_OK, ['Access-Control-Allow-Origin' => '*'])
        );

        self::assertSame('https://allowed.example.org', $response->headers->get('Access-Control-Allow-Origin'));
        self::assertStringContainsString('Origin', (string) $response->headers->get('Vary'));
    }

    /**
     * Ruft die global registrierte Middleware mit einer festen Antwort auf.
     *
     * @param  Request  $request  Synthetische Anfrage.
     * @param  Response  $response  Antwort der nachgelagerten Middleware.
     * @return Response Antwort mit den globalen Sicherheitsheadern.
     */
    private function dispatch(Request $request, Response $response): Response
    {
        /** @var ForceDomain $middleware */
        $middleware = app(ForceDomain::class);
        $result = $middleware->handle(
            $request,
            static function (Request $handledRequest) use ($request, $response): Response {
                self::assertSame($request, $handledRequest);

                return $response;
            }
        );

        self::assertInstanceOf(Response::class, $result);

        return $result;
    }
}
