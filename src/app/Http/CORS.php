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

namespace App\Http;

use App\Http\Middleware\Authenticate as AppAuthenticate;
use App\Http\Middleware\Cors as CorsMiddleware;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hilfsmethoden für konfigurierte Origins und öffentliche Embed-Routen.
 *
 * Origins werden auf Schema, Host und Port normalisiert. Eine im Embed-Link
 * angegebene Origin gilt nur, wenn sie dem Browser-Origin-Header entspricht.
 */
class CORS
{
    /**
     * Prüft, ob die Anfrage eine öffentliche Route mit CORS-Middleware bedient.
     *
     * Authentifizierte CORS-Routen bleiben von der öffentlichen Embed-Freigabe
     * ausgeschlossen und verwenden weiterhin die konfigurierte Origin-Allowlist.
     *
     * @param  Request  $request  Eingehende HTTP-Anfrage.
     * @return bool True für explizit mit CORS geschützte, nicht authentifizierte Routen.
     */
    public static function isPublicEmbedRequest(Request $request): bool
    {
        $route = $request->route();
        if (! $route instanceof Route) {
            return false;
        }

        $middleware = $route->gatherMiddleware();
        $hasCorsMiddleware = in_array(CorsMiddleware::class, $middleware, true)
            || in_array('cors', $middleware, true);
        if (! $hasCorsMiddleware) {
            return false;
        }

        foreach ($middleware as $middlewareName) {
            if (! is_string($middlewareName)) {
                continue;
            }

            if (
                in_array($middlewareName, [Authenticate::class, AppAuthenticate::class, 'auth'], true)
                || str_starts_with($middlewareName, 'auth:')
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Prüft, ob der Embed-Link eine explizite Origin-Angabe enthält.
     *
     * @param  Request  $request  Eingehende HTTP-Anfrage.
     * @return bool True, wenn einer der unterstützten Origin-Parameter vorhanden ist.
     */
    public static function hasEmbedOriginParameter(Request $request): bool
    {
        return $request->query->has('cors-origin') || $request->query->has('corsOrigin');
    }

    /**
     * Liefert die normalisierte Origin aus einem Embed-Link.
     *
     * @param  Request  $request  Eingehende HTTP-Anfrage.
     * @return string|null Normalisierte Link-Origin oder null bei fehlendem bzw. ungültigem Wert.
     */
    public static function embedOrigin(Request $request): ?string
    {
        foreach (['cors-origin', 'corsOrigin'] as $parameter) {
            $origin = $request->query($parameter);
            if (! is_string($origin)) {
                continue;
            }

            $normalized = self::normalizeOrigin($origin);
            if ($normalized !== null) {
                return $normalized;
            }
        }

        return null;
    }

    /**
     * Prüft, ob der Browser-Request von der im Embed-Link angegebenen Origin kommt.
     *
     * @param  Request  $request  Anfrage mit Origin-Header und Embed-Link-Parameter.
     * @return bool True, wenn beide Origins übereinstimmen.
     */
    public static function requestMatchesEmbedOrigin(Request $request): bool
    {
        $origin = $request->headers->get('Origin');
        $normalizedRequestOrigin = is_string($origin) ? self::normalizeOrigin($origin) : null;
        $embedOrigin = self::embedOrigin($request);

        return $normalizedRequestOrigin !== null && $normalizedRequestOrigin === $embedOrigin;
    }

    /**
     * Entfernt einen abschließenden Schrägstrich aus einer konfigurierten URL.
     *
     * @param  string  $url  Konfigurierte URL, gegebenenfalls mit abschließendem Schrägstrich.
     * @return string URL ohne abschließenden Schrägstrich.
     */
    public static function formatUrl($url)
    {
        if (substr($url, -1) == '/') {
            $url = substr($url, 0, -1);
        }

        return $url;
    }

    /**
     * Normalisiert eine Origin auf Schema, Host und Port.
     *
     * Ungültige Werte, Wildcards und `null` werden verworfen, damit sie nie
     * als erlaubte Origin in einen Antwortheader gelangen können.
     *
     * @param  string|null  $url  Zu prüfende Origin oder URL.
     * @return string|null Normalisierte Origin oder null bei ungültiger Eingabe.
     */
    public static function normalizeOrigin(?string $url): ?string
    {
        if ($url === null || $url === '' || $url === '*') {
            return null;
        }

        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) $parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower((string) $parts['host']);
        if ($host === '' || str_contains($host, '*')) {
            return null;
        }

        $port = isset($parts['port']) ? ':'.(int) $parts['port'] : '';

        return $scheme.'://'.$host.$port;
    }

    /**
     * Prüft eine Origin gegen die konfigurierte Allowlist.
     *
     * @param  string  $origin  Origin aus dem HTTP-Request.
     * @return bool True, wenn die Origin ausdrücklich erlaubt ist.
     */
    public static function isAllowedOrigin(string $origin): bool
    {
        $normalized = self::normalizeOrigin($origin);
        if ($normalized === null) {
            return false;
        }

        $allowedOrigins = config('cors.allowed_origins', []);
        if (! is_array($allowedOrigins)) {
            return false;
        }

        foreach ($allowedOrigins as $allowedOrigin) {
            if (is_string($allowedOrigin) && self::normalizeOrigin($allowedOrigin) === $normalized) {
                return true;
            }
        }

        return false;
    }

    /**
     * Liefert die normalisierte Origin, wenn sie in der Allowlist steht.
     *
     * @param  string|null  $origin  Origin aus dem HTTP-Request.
     * @return string|null Erlaubte und normalisierte Origin oder null.
     */
    public static function allowedOrigin(?string $origin): ?string
    {
        if ($origin === null || ! self::isAllowedOrigin($origin)) {
            return null;
        }

        return self::normalizeOrigin($origin);
    }

    /**
     * Ergänzt eine Antwort um `Vary: Origin`, ohne vorhandene Werte zu verlieren.
     *
     * @param  Response  $response  Antwort, deren Vary-Header ergänzt wird.
     */
    public static function addVaryOrigin(Response $response): void
    {
        $vary = $response->headers->get('Vary');
        $values = $vary === null ? [] : array_map('trim', explode(',', $vary));
        if (! in_array('Origin', $values, true)) {
            $values[] = 'Origin';
        }

        $response->headers->set('Vary', implode(', ', $values));
    }
}
