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
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace App\Http\Middleware;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Projekt-spezifische CSRF-Middleware mit den Ausnahmen für den Livechat.
 *
 * Der Klassenname bleibt erhalten, weil er als Middleware-Alias und in der
 * Sanctum-Konfiguration referenziert wird; die veraltete Laravel-Basisklasse
 * wurde durch PreventRequestForgery ersetzt. Der XSRF-Cookie kann über
 * `session.xsrf_cookie_name` präfigiert werden; für bestehende JavaScript-
 * Clients bleibt zusätzlich der Name `XSRF-TOKEN` erhalten.
 */
class VerifyCsrfToken extends Middleware
{
    /** Name des XSRF-Cookies für bestehende JavaScript-Clients. */
    private const LEGACY_COOKIE_NAME = 'XSRF-TOKEN';

    /**
     * Indicates whether the XSRF-TOKEN cookie should be set on the response.
     *
     * @var bool
     */
    protected $addHttpCookie = true;

    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        '/livechat/message/*',
    ];

    /**
     * Setzt den konfigurierten XSRF-Cookie und den Namen für Bestandsclients.
     *
     * @param  Request  $request  Anfrage mit der Session.
     * @param  Response  $response  Antwort, die um die Cookies ergänzt wird.
     * @return Response Antwort mit einem oder zwei XSRF-Cookies.
     */
    protected function addCookieToResponse($request, $response)
    {
        /** @var Request $request */
        $target = $response instanceof Responsable ? $response->toResponse($request) : $response;
        if (! $target instanceof Response) {
            return $response;
        }

        /** @var array<string, mixed> $config */
        $config = config('session');
        $name = $config['xsrf_cookie_name'] ?? self::LEGACY_COOKIE_NAME;
        $name = is_string($name) && $name !== '' ? $name : self::LEGACY_COOKIE_NAME;

        $target->headers->setCookie($this->buildCookie($request, $config, $name));
        if ($name !== self::LEGACY_COOKIE_NAME) {
            $target->headers->setCookie($this->buildCookie($request, $config, self::LEGACY_COOKIE_NAME));
        }

        return $target;
    }

    /**
     * Erzeugt den XSRF-Cookie mit dem konfigurierten Namen.
     *
     * @param  Request  $request  Anfrage mit der Session.
     * @param  array<string, mixed>  $config  Sessionkonfiguration.
     * @return Cookie XSRF-Cookie ohne HttpOnly-Flag.
     */
    protected function newCookie($request, $config)
    {
        /** @var Request $request */
        /** @var array<string, mixed> $config */
        $name = $config['xsrf_cookie_name'] ?? self::LEGACY_COOKIE_NAME;

        return $this->buildCookie(
            $request,
            $config,
            is_string($name) && $name !== '' ? $name : self::LEGACY_COOKIE_NAME
        );
    }

    /**
     * Baut einen XSRF-Cookie mit den Transporteinstellungen der Session.
     *
     * @param  Request  $request  Anfrage mit der Session.
     * @param  array<string, mixed>  $config  Sessionkonfiguration.
     * @param  string  $name  Name des zu setzenden Cookies.
     * @return Cookie XSRF-Cookie mit dem Token der Session.
     */
    private function buildCookie(Request $request, array $config, string $name): Cookie
    {
        $lifetime = $config['lifetime'] ?? 120;
        $path = $config['path'] ?? '/';
        $domain = $config['domain'] ?? null;
        $sameSite = $this->normalizeSameSite($config['same_site'] ?? null);

        $token = $request->session()->token();

        return new Cookie(
            $name,
            is_string($token) ? $token : '',
            $this->availableAt(60 * (is_numeric($lifetime) ? (int) $lifetime : 120)),
            is_string($path) ? $path : '/',
            is_string($domain) ? $domain : null,
            ($config['secure'] ?? false) === true,
            false,
            false,
            $sameSite,
            ($config['partitioned'] ?? false) === true
        );
    }

    /**
     * Prüft den konfigurierten SameSite-Wert und führt ihn auf zulässige Werte zurück.
     *
     * Der Cookie-Konstruktor akzeptiert nur die vier Literale und `null`. Gültige
     * Werte bleiben unverändert; fehlende oder ungültige Werte werden auf `null`
     * zurückgeführt, damit eine Fehlkonfiguration die Anfrage nicht abbricht.
     *
     * @param  mixed  $sameSite  Wert aus `session.same_site`.
     * @return ''|'lax'|'none'|'strict'|null Zulässiger SameSite-Wert oder `null` als Fallback.
     */
    private function normalizeSameSite(mixed $sameSite): ?string
    {
        if (! is_string($sameSite)) {
            return null;
        }

        return match ($sameSite) {
            '' => '',
            'lax' => 'lax',
            'none' => 'none',
            'strict' => 'strict',
            default => null,
        };
    }
}
