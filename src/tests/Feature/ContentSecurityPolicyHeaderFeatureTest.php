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

use App\Http\Middleware\ContentSecurityPolicyReportOnly;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Prüft die gesetzten CSP-Header und den Wechsel zwischen Melde- und Erzwingungsmodus.
 */
final class ContentSecurityPolicyHeaderFeatureTest extends TestCase
{
    /**
     * Eine HTML-Antwort enthält die vollständige Inventur ohne pauschale Wildcards.
     */
    public function test_report_only_header_covers_the_documented_source_inventory(): void
    {
        config()->set('csp.enforce', false);

        $response = $this->get('/__test/500');
        $response->assertStatus(500);

        $policy = $response->headers->get('Content-Security-Policy-Report-Only');
        self::assertIsString($policy);
        self::assertNull($response->headers->get('Content-Security-Policy'));

        foreach ([
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            "object-src 'none'",
            "script-src 'self'",
            "style-src 'self'",
            "style-src-attr 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            "connect-src 'self'",
            "frame-src 'self'",
            "media-src 'self' data: blob:",
            "worker-src 'self' blob:",
            'report-uri /csp-report',
        ] as $directive) {
            self::assertStringContainsString($directive, $policy);
        }

        self::assertStringNotContainsString('*', $policy);
        self::assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $policy);
        self::assertSame(1, substr_count($policy, "'unsafe-inline'"));
        self::assertStringNotContainsString('www.recaptcha.net', $policy);
        self::assertStringContainsString('https://cdn.pixabay.com', $policy);
        self::assertStringContainsString('https://backend.online-geplant.de', $policy);
        self::assertSame(1, preg_match('/connect-src \'self\'(?: \S+)* https:\/\/www.google.com(?:;|$)/', $policy));

        if (Vite::isRunningHot()) {
            $hotUrl = parse_url(trim((string) file_get_contents((string) Vite::hotFile())));
            self::assertIsArray($hotUrl);
            $hotHost = $hotUrl['host'] ?? null;
            $hotPort = $hotUrl['port'] ?? null;
            self::assertIsString($hotHost);
            self::assertIsInt($hotPort);
            $hotOrigin = 'http://'.$hotHost.':'.$hotPort;
            self::assertStringContainsString('ws://'.$hotHost.':'.$hotPort, $policy);
            foreach (['style-src', 'img-src', 'font-src'] as $directive) {
                self::assertSame(
                    1,
                    preg_match('/(?:^|; )'.$directive.' ([^;]+)/', $policy, $directiveSources),
                );
                self::assertStringContainsString($hotOrigin, $directiveSources[1]);
            }
        }

        $clientPort = filter_var(config('broadcasting.connections.pusher.options.client_port'), FILTER_VALIDATE_INT);
        self::assertNotFalse($clientPort);
        self::assertStringContainsString(":{$clientPort}", $policy);
        $scheme = config('broadcasting.connections.pusher.options.scheme') === 'https' ? 'wss://' : 'ws://';
        self::assertStringContainsString($scheme, $policy);

        self::assertSame(1, preg_match("/script-src 'self' 'nonce-([A-Za-z0-9+\\/=]+)'/", $policy, $matches));
        self::assertSame(2, substr_count($policy, 'nonce-'.$matches[1]));
        self::assertSame(
            1,
            preg_match("/script-src 'self' 'nonce-[^']+' https:\/\/cdnjs.cloudflare.com https:\/\/cdn.datatables.net https:\/\/cdn.jsdelivr.net https:\/\/code.jquery.com https:\/\/maxcdn.bootstrapcdn.com https:\/\/use.fontawesome.com https:\/\/www.google.com https:\/\/www.gstatic.com(?:;|$)/", $policy),
        );

        // Die 500er-Debugseite stammt vom Framework; die Nonce-Ausgabe wird
        // daher an einer echten Anwendungsseite geprüft.
        $login = $this->get('/login');
        $loginPolicy = (string) $login->headers->get('Content-Security-Policy-Report-Only');
        self::assertSame(1, preg_match("/'nonce-([A-Za-z0-9+\\/=]+)'/", $loginPolicy, $loginMatches));
        self::assertStringContainsString('nonce="'.$loginMatches[1].'"', (string) $login->getContent());
    }

    /**
     * Die von @vite erzeugten Skript-Tags tragen die Nonce der Antwort.
     *
     * Nur damit laden die Development-Skripte von der gesonderten Vite-Origin
     * auch unter der erzwungenen CSP, ohne dass die Policy um eine Host-Origin
     * oder unsafe-inline erweitert wird.
     */
    public function test_vite_tags_carry_the_response_nonce(): void
    {
        config()->set('csp.enforce', true);

        $response = $this->get('/login');
        $response->assertOk();

        $policy = (string) $response->headers->get('Content-Security-Policy');
        self::assertSame(1, preg_match("/script-src 'self' 'nonce-([A-Za-z0-9+\\/=]+)'/", $policy, $matches));

        $html = (string) $response->getContent();
        preg_match_all('/<script[^>]+src="[^"]+"[^>]*>/', $html, $tags);
        self::assertNotEmpty($tags[0]);
        foreach ($tags[0] as $tag) {
            self::assertStringContainsString('nonce="'.$matches[1].'"', $tag);
        }
        self::assertSame(
            1,
            preg_match('/<meta property="csp-nonce" nonce="'.preg_quote($matches[1], '/').'">/', $html),
        );
    }

    /**
     * Der Erzwingungsmodus sendet dieselbe Policy unter dem erzwingenden Header.
     */
    public function test_enforce_mode_replaces_report_only_header(): void
    {
        config()->set('csp.enforce', false);
        $reportOnly = $this->get('/__test/500')->headers->get('Content-Security-Policy-Report-Only');
        self::assertIsString($reportOnly);

        config()->set('csp.enforce', true);

        $response = $this->get('/__test/500');
        $enforced = $response->headers->get('Content-Security-Policy');
        self::assertIsString($enforced);
        self::assertSame($this->withoutNonceValues($reportOnly), $this->withoutNonceValues($enforced));
        self::assertNull($response->headers->get('Content-Security-Policy-Report-Only'));
    }

    /**
     * Nicht-HTML-Antworten erhalten keine CSP, damit Downloads und Reports unberührt bleiben.
     */
    public function test_non_html_responses_have_no_csp_header(): void
    {
        config()->set('csp.enforce', true);

        $response = $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], '{}');
        $response->assertNoContent();

        self::assertNull($response->headers->get('Content-Security-Policy'));
        self::assertNull($response->headers->get('Content-Security-Policy-Report-Only'));
    }

    /**
     * Öffentliche Einbettungen dürfen fremd eingebettet werden und externe Audioquellen laden.
     */
    public function test_embed_routes_omit_frame_ancestors_and_media_src(): void
    {
        config()->set('csp.enforce', true);
        /** @var ContentSecurityPolicyReportOnly $middleware */
        $middleware = app(ContentSecurityPolicyReportOnly::class);

        $embed = $middleware->handle(
            Request::create('/services/embed/cities/1'),
            static fn () => new Response('<html></html>', Response::HTTP_OK, ['Content-Type' => 'text/html']),
        );
        $embedPolicy = $embed->headers->get('Content-Security-Policy');
        self::assertIsString($embedPolicy);
        self::assertStringNotContainsString('frame-ancestors', $embedPolicy);
        self::assertStringNotContainsString('media-src', $embedPolicy);

        $app = $middleware->handle(
            Request::create('/home'),
            static fn () => new Response('<html></html>', Response::HTTP_OK, ['Content-Type' => 'text/html']),
        );
        $appPolicy = $app->headers->get('Content-Security-Policy');
        self::assertIsString($appPolicy);
        self::assertStringContainsString("frame-ancestors 'self'", $appPolicy);
        self::assertStringContainsString('media-src', $appPolicy);
        self::assertStringContainsString('https://demo.pfarrplaner.de', $appPolicy);
    }

    /**
     * Ersetzt die zufällige Nonce, damit zwei Policies inhaltlich vergleichbar sind.
     *
     * @param  string  $policy  Vollständiger CSP-Header.
     * @return string Policy ohne Nonce-Werte.
     */
    private function withoutNonceValues(string $policy): string
    {
        return preg_replace("/'nonce-[^']+'/", "'nonce-X'", $policy) ?? $policy;
    }
}
