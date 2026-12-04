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

use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

/**
 * Prüft die Cookie-Präfixe und die Kompatibilität des XSRF-Cookies.
 */
final class CookieHeadersFeatureTest extends TestCase
{
    /**
     * HTTPS ohne Domain erhält __Host- und __Secure--Präfixe.
     */
    public function test_secure_host_only_cookies_get_prefixes(): void
    {
        $configuration = $this->loadSessionConfiguration([
            'APP_URL' => 'https://app.example.org',
        ]);

        self::assertSame('__Host-pfarrplaner_session', $configuration['cookie']);
        self::assertSame('__Secure-XSRF-TOKEN', $configuration['xsrf_cookie_name']);
        self::assertTrue($configuration['secure']);
    }

    /**
     * Reines HTTP behält die bisherigen Namen, damit lokale Anmeldung funktioniert.
     */
    public function test_plain_http_keeps_legacy_cookie_names(): void
    {
        $configuration = $this->loadSessionConfiguration([
            'APP_URL' => 'http://localhost:8180',
        ]);

        self::assertSame('pfarrplaner_session', $configuration['cookie']);
        self::assertSame('XSRF-TOKEN', $configuration['xsrf_cookie_name']);
        self::assertFalse($configuration['secure']);
    }

    /**
     * Ein Domain-weites Session-Cookie darf kein __Host--Präfix erhalten.
     */
    public function test_domain_cookie_is_not_prefixed_as_host_cookie(): void
    {
        $configuration = $this->loadSessionConfiguration([
            'APP_URL' => 'https://app.example.org',
            'SESSION_DOMAIN' => 'example.org',
        ]);

        self::assertSame('pfarrplaner_session', $configuration['cookie']);
        self::assertSame('__Secure-XSRF-TOKEN', $configuration['xsrf_cookie_name']);
    }

    /**
     * Explizit deaktivierte Präfixe und bereits präfigierte Namen werden nicht verdoppelt.
     */
    public function test_prefix_settings_are_respected_without_duplication(): void
    {
        $withoutPrefix = $this->loadSessionConfiguration([
            'APP_URL' => 'https://app.example.org',
            'SESSION_COOKIE_PREFIX' => '',
            'XSRF_COOKIE_PREFIX' => '',
        ]);
        self::assertSame('pfarrplaner_session', $withoutPrefix['cookie']);
        self::assertSame('XSRF-TOKEN', $withoutPrefix['xsrf_cookie_name']);

        $alreadyPrefixed = $this->loadSessionConfiguration([
            'APP_URL' => 'https://app.example.org',
            'SESSION_COOKIE' => '__Host-custom_session',
            'XSRF_COOKIE_NAME' => '__Secure-CSRF',
        ]);
        self::assertSame('__Host-custom_session', $alreadyPrefixed['cookie']);
        self::assertSame('__Secure-CSRF', $alreadyPrefixed['xsrf_cookie_name']);
    }

    /**
     * Der präfigierte XSRF-Cookie wird zusätzlich unter dem alten Namen gesetzt.
     */
    public function test_prefixed_xsrf_cookie_keeps_legacy_client_cookie(): void
    {
        config()->set('session.xsrf_cookie_name', '__Secure-XSRF-TOKEN');
        config()->set('session.secure', true);

        $response = $this->get('/login');
        $response->assertOk();

        $cookies = $response->baseResponse->headers->getCookies();
        $names = array_map(static fn (Cookie $cookie): string => $cookie->getName(), $cookies);

        self::assertContains('__Secure-XSRF-TOKEN', $names);
        self::assertContains('XSRF-TOKEN', $names);

        foreach ($cookies as $cookie) {
            if (in_array($cookie->getName(), ['__Secure-XSRF-TOKEN', 'XSRF-TOKEN'], true)) {
                self::assertTrue($cookie->isSecure());
                self::assertFalse($cookie->isHttpOnly());
                self::assertSame('/', $cookie->getPath());
            }
        }
    }

    /**
     * Ohne Präfix wird nur der klassische XSRF-Cookie ausgeliefert.
     */
    public function test_unprefixed_xsrf_cookie_is_set_once(): void
    {
        config()->set('session.xsrf_cookie_name', 'XSRF-TOKEN');

        $response = $this->get('/login');
        $response->assertOk();

        $names = array_map(
            static fn (Cookie $cookie): string => $cookie->getName(),
            $response->baseResponse->headers->getCookies()
        );

        self::assertSame(1, count(array_keys($names, 'XSRF-TOKEN', true)));
        self::assertNotContains('__Secure-XSRF-TOKEN', $names);
    }

    /**
     * Lädt config/session.php mit temporären Umgebungswerten.
     *
     * @param  array<string, string>  $values  Zu setzende Umgebungsvariablen.
     * @return array{cookie: string, xsrf_cookie_name: string, secure: bool} Relevante Cookie-Einstellungen.
     */
    private function loadSessionConfiguration(array $values): array
    {
        $defaults = [
            'APP_NAME' => 'Pfarrplaner',
            'APP_URL' => 'http://localhost',
            'SESSION_SECURE_COOKIE' => '',
            'SESSION_DOMAIN' => '',
            'SESSION_COOKIE_PREFIX' => '__Host-',
            'XSRF_COOKIE_PREFIX' => '__Secure-',
            'XSRF_COOKIE_NAME' => 'XSRF-TOKEN',
        ];
        $values = array_merge($defaults, $values);

        $original = [];
        foreach (array_keys($values) as $key) {
            $original[$key] = [
                'env_exists' => array_key_exists($key, $_ENV),
                'env_value' => $_ENV[$key] ?? null,
                'server_exists' => array_key_exists($key, $_SERVER),
                'server_value' => $_SERVER[$key] ?? null,
                'process_value' => getenv($key),
            ];
        }

        try {
            foreach ($values as $key => $value) {
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
                putenv($key.'='.$value);
            }

            $configuration = require base_path('config/session.php');
            self::assertIsArray($configuration);

            $cookie = $configuration['cookie'] ?? null;
            $xsrfCookie = $configuration['xsrf_cookie_name'] ?? null;
            $secure = $configuration['secure'] ?? null;
            self::assertIsString($cookie);
            self::assertIsString($xsrfCookie);
            self::assertIsBool($secure);

            return ['cookie' => $cookie, 'xsrf_cookie_name' => $xsrfCookie, 'secure' => $secure];
        } finally {
            foreach ($original as $key => $saved) {
                if ($saved['env_exists']) {
                    $_ENV[$key] = $saved['env_value'];
                } else {
                    unset($_ENV[$key]);
                }
                if ($saved['server_exists']) {
                    $_SERVER[$key] = $saved['server_value'];
                } else {
                    unset($_SERVER[$key]);
                }
                if ($saved['process_value'] === false) {
                    putenv($key);
                } else {
                    putenv($key.'='.$saved['process_value']);
                }
            }
        }
    }
}
