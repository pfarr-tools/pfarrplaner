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

use Symfony\Component\HttpFoundation\Response;

/**
 * Hilfsmethoden für CORS-konfigurierte Origins.
 *
 * Die Normalisierung stellt sicher, dass nur vollständige HTTP(S)-Origins
 * verglichen werden. Request-Parameter werden nicht als Origin übernommen.
 */
class CORS
{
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
