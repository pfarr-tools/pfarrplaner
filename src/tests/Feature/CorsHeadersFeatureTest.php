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

use App\Http\Middleware\Cors;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Prüft CORS-Header öffentlicher Embeds und allowlist-geschützter Routen.
 */
final class CorsHeadersFeatureTest extends TestCase
{
    /**
     * Eine konfigurierte Origin erhält ihren exakten Wert und Vary: Origin.
     */
    public function test_allowed_origin_gets_an_exact_allow_origin_header(): void
    {
        config()->set('cors.allowed_origins', ['https://embed.example.org']);

        $response = $this->dispatchCors('/report/demo/embed?cors-origin=https://evil.example', 'https://embed.example.org');

        self::assertSame('https://embed.example.org', $response->headers->get('Access-Control-Allow-Origin'));
        self::assertStringContainsString('Origin', (string) $response->headers->get('Vary'));
        self::assertStringNotContainsString('*', (string) $response->headers->get('Access-Control-Allow-Origin'));
        self::assertNull($response->headers->get('X-CORS-MIDDLEWARE-ADDED'));
    }

    /**
     * Eine unbekannte Origin erhält keinen CORS-Header, auch nicht über Request-Parameter.
     */
    public function test_unknown_origin_is_not_reflected(): void
    {
        config()->set('cors.allowed_origins', ['https://embed.example.org']);

        $response = $this->dispatchCors('/report/demo/embed?corsOrigin=https://evil.example', 'https://evil.example');

        self::assertNull($response->headers->get('Access-Control-Allow-Origin'));
        self::assertNull($response->headers->get('Access-Control-Allow-Credentials'));
        self::assertNull($response->headers->get('Vary'));
    }

    /**
     * Öffentliche Embed-Routen geben die im Embed-Link angegebene Origin frei.
     */
    public function test_public_embed_allows_its_configured_link_origin(): void
    {
        config()->set('cors.allowed_origins', ['https://trusted.example.org']);
        Route::get('/_test/public-embed', static fn () => response('ok'))
            ->middleware(Cors::class)
            ->name('cors.test.public-embed');

        $response = $this->withHeader('Origin', 'https://external.example.org')
            ->get('/_test/public-embed?cors-origin=https://external.example.org');

        $response->assertOk();
        $response->assertHeader('Access-Control-Allow-Origin', 'https://external.example.org');
        self::assertNull($response->headers->get('Access-Control-Allow-Credentials'));
        self::assertStringContainsString('Origin', (string) $response->headers->get('Vary'));
    }

    /**
     * Eine Embed-Origin gibt keine Antwort für eine andere Browser-Origin frei.
     */
    public function test_public_embed_does_not_allow_a_different_origin_from_its_link(): void
    {
        config()->set('cors.allowed_origins', ['https://trusted.example.org']);
        Route::get('/_test/mismatched-public-embed', static fn () => response('ok'))
            ->middleware(Cors::class)
            ->name('cors.test.mismatched-public-embed');

        $response = $this->withHeader('Origin', 'https://external.example.org')
            ->get('/_test/mismatched-public-embed?corsOrigin=https://trusted.example.org');

        $response->assertOk();
        self::assertNull($response->headers->get('Access-Control-Allow-Origin'));
    }

    /**
     * Authentifizierte Routen erhalten keine öffentliche Wildcard-Freigabe.
     */
    public function test_authenticated_cors_route_does_not_get_a_wildcard(): void
    {
        config()->set('cors.allowed_origins', []);
        Route::get('/_test/private-embed', static fn () => response('private'))
            ->middleware([Cors::class, 'auth'])
            ->name('cors.test.private-embed');

        $response = $this->withHeader('Origin', 'https://external.example.org')
            ->get('/_test/private-embed');

        self::assertNull($response->headers->get('Access-Control-Allow-Origin'));
    }

    /**
     * Ohne Origin-Header wird keine CORS-Freigabe erteilt.
     */
    public function test_request_without_origin_gets_no_cors_header(): void
    {
        config()->set('cors.allowed_origins', ['https://embed.example.org']);

        $response = $this->dispatchCors('/report/demo/embed', null);

        self::assertNull($response->headers->get('Access-Control-Allow-Origin'));
    }

    /**
     * Die Standardkonfiguration leitet die Origin aus APP_URL ab und nie aus einem Wildcard.
     */
    public function test_default_configuration_uses_app_url_without_wildcard(): void
    {
        $origins = $this->loadCorsConfiguration('', 'https://app.example.org');
        self::assertSame(['https://app.example.org'], $origins);

        $wildcardOrigins = $this->loadCorsConfiguration('*', 'https://app.example.org');
        self::assertSame(['https://app.example.org'], $wildcardOrigins);
        self::assertNotContains('*', $wildcardOrigins);
    }

    /**
     * Explizit konfigurierte Origins werden normalisiert und ohne Wildcard übernommen.
     */
    public function test_explicit_origins_are_normalized(): void
    {
        $origins = $this->loadCorsConfiguration(
            ' https://a.example.org/ , https://b.example.org:8443 , * , ftp://c.example.org',
            'https://app.example.org'
        );

        self::assertSame(['https://a.example.org', 'https://b.example.org:8443'], $origins);
    }

    /**
     * Ruft die CORS-Middleware mit einer synthetischen Anfrage auf.
     *
     * @param  string  $uri  Angeforderter Pfad samt Query-String.
     * @param  string|null  $origin  Origin-Header der Anfrage oder null.
     * @return Response Antwort der Middleware.
     */
    private function dispatchCors(string $uri, ?string $origin): Response
    {
        $server = $origin === null ? [] : ['HTTP_ORIGIN' => $origin];
        $request = Request::create($uri, 'GET', [], [], [], $server);

        return (new Cors)->handle(
            $request,
            static function (Request $handledRequest): Response {
                self::assertSame('GET', $handledRequest->getMethod());

                return new Response('ok', Response::HTTP_OK);
            }
        );
    }

    /**
     * Lädt config/cors.php mit temporären Umgebungswerten.
     *
     * @param  string  $allowedOrigins  Wert für CORS_ALLOWED_ORIGINS.
     * @param  string  $appUrl  Wert für APP_URL.
     * @return list<string> Konfigurierte Origins.
     */
    private function loadCorsConfiguration(string $allowedOrigins, string $appUrl): array
    {
        $original = [];
        foreach (['CORS_ALLOWED_ORIGINS', 'APP_URL'] as $key) {
            $original[$key] = [
                'env_exists' => array_key_exists($key, $_ENV),
                'env_value' => $_ENV[$key] ?? null,
                'server_exists' => array_key_exists($key, $_SERVER),
                'server_value' => $_SERVER[$key] ?? null,
                'process_value' => getenv($key),
            ];
        }

        try {
            $this->setEnvironmentValue('CORS_ALLOWED_ORIGINS', $allowedOrigins);
            $this->setEnvironmentValue('APP_URL', $appUrl);

            $configuration = require base_path('config/cors.php');
            self::assertIsArray($configuration);
            $origins = $configuration['allowed_origins'] ?? null;
            self::assertIsArray($origins);

            /** @var list<string> $origins */
            return array_values($origins);
        } finally {
            foreach ($original as $key => $values) {
                if ($values['env_exists']) {
                    $_ENV[$key] = $values['env_value'];
                } else {
                    unset($_ENV[$key]);
                }
                if ($values['server_exists']) {
                    $_SERVER[$key] = $values['server_value'];
                } else {
                    unset($_SERVER[$key]);
                }
                if ($values['process_value'] === false) {
                    putenv($key);
                } else {
                    putenv($key.'='.$values['process_value']);
                }
            }
        }
    }

    /**
     * Setzt einen Umweltwert in allen von Laravel genutzten Adaptern.
     *
     * @param  string  $key  Name der Umgebungsvariable.
     * @param  string  $value  Neuer Wert.
     */
    private function setEnvironmentValue(string $key, string $value): void
    {
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
        putenv($key.'='.$value);
    }
}
