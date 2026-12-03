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

use App\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Prüft, dass nur konkrete Proxies vertraut werden und Forwarded-Header bereinigt sind.
 */
final class TrustProxiesHeadersFeatureTest extends TestCase
{
    /**
     * Ein Wildcard in beiden Konfigurationswerten führt zur sicheren Auffangliste.
     */
    public function test_wildcard_proxy_configuration_is_never_trusted(): void
    {
        config()->set('octane.trusted_proxies', '*');
        config()->set('octane.trust_proxies', '*');

        $proxies = $this->configuredProxies(new TrustProxies);

        self::assertNotContains('*', $proxies);
        self::assertNotContains('**', $proxies);
        self::assertNotContains('0.0.0.0/0', $proxies);
        self::assertNotContains('::/0', $proxies);
        self::assertContains('127.0.0.1', $proxies);
    }

    /**
     * Konfigurierte IPs und CIDR-Blöcke werden übernommen, ungültige Werte verworfen.
     */
    public function test_only_valid_proxy_addresses_are_used(): void
    {
        config()->set('octane.trusted_proxies', '192.0.2.10, 2001:db8::1/64, *, example.org');
        config()->set('octane.trust_proxies', '*');

        $proxies = $this->configuredProxies(new TrustProxies);

        self::assertSame(['192.0.2.10', '2001:db8::1/64'], $proxies);
    }

    /**
     * Ein gespooftes X-Forwarded-For eines externen Clients bleibt wirkungslos.
     */
    public function test_spoofed_forwarded_for_from_untrusted_client_is_ignored(): void
    {
        config()->set('octane.trusted_proxies', '127.0.0.1');
        config()->set('octane.trust_proxies', '');

        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.10',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.5',
        ]);

        $this->handleWith($request);

        self::assertSame('203.0.113.10', $request->getClientIp());
    }

    /**
     * Hinter einem konfigurierten Proxy wird die weitergeleitete Client-IP übernommen.
     */
    public function test_forwarded_for_from_trusted_proxy_is_used(): void
    {
        config()->set('octane.trusted_proxies', '127.0.0.1');
        config()->set('octane.trust_proxies', '');

        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.5',
        ]);

        $this->handleWith($request);

        self::assertSame('198.51.100.5', $request->getClientIp());
    }

    /**
     * Ein vom Client gesetzter Forwarded-Header wird vor der Anwendung entfernt.
     */
    public function test_rfc7239_forwarded_header_is_removed(): void
    {
        config()->set('octane.trusted_proxies', '127.0.0.1');
        config()->set('octane.trust_proxies', '');

        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_FORWARDED' => 'for=198.51.100.5',
        ]);

        $this->handleWith($request);

        self::assertFalse($request->headers->has('Forwarded'));
        self::assertFalse($request->server->has('HTTP_FORWARDED'));
    }

    /**
     * Setzt die vertrauenswürdigen Proxies zwischen Tests zurück.
     */
    protected function tearDown(): void
    {
        Request::setTrustedProxies([], 0);

        parent::tearDown();
    }

    /**
     * Liest die konfigurierten Proxies aus der Middleware.
     *
     * @param  TrustProxies  $middleware  Zu prüfende Middleware.
     * @return list<string> Konfigurierte Proxies.
     */
    private function configuredProxies(TrustProxies $middleware): array
    {
        $property = new ReflectionProperty(TrustProxies::class, 'proxies');
        $property->setAccessible(true);
        $value = $property->getValue($middleware);

        if (! is_array($value)) {
            self::fail('Die Trust-Proxies müssen als konkrete Liste vorliegen.');
        }

        return array_values(array_filter($value, is_string(...)));
    }

    /**
     * Leitet eine Anfrage durch die TrustProxies-Middleware.
     *
     * @param  Request  $request  Synthetische Anfrage.
     */
    private function handleWith(Request $request): void
    {
        (new TrustProxies)->handle(
            $request,
            static function (Request $handledRequest) use ($request): Response {
                self::assertSame($request, $handledRequest);

                return new Response('ok');
            }
        );
    }
}
