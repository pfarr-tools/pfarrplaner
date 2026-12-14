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

use App\Http\CORS as CorsHelper;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Setzt CORS-Header für öffentliche Einbettungen und konfigurierte Origins.
 *
 * Öffentliche Embed-Routen erlauben die im Link angegebene Origin, wenn sie
 * mit dem Browser-Origin-Header übereinstimmt. Alle übrigen Routen verwenden
 * die konfigurierte Allowlist.
 */
class Cors
{
    /**
     * Ergänzt öffentliche Embed-Antworten oder Antworten erlaubter Origins um CORS-Header.
     *
     * @param  Request  $request  Eingehende HTTP-Anfrage mit dem Origin-Header.
     * @param  Closure(Request): Response  $next  Nächste Middleware.
     *
     * @param-immediately-invoked-callable $next Middleware wird in dieser Methode direkt aufgerufen
     *
     * @return Response Antwort mit passenden CORS-Headern.
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (
            CorsHelper::isPublicEmbedRequest($request)
            && CorsHelper::hasEmbedOriginParameter($request)
        ) {
            $response->headers->remove('Access-Control-Allow-Credentials');

            if ($request->headers->has('Origin') && CorsHelper::requestMatchesEmbedOrigin($request)) {
                $embedOrigin = CorsHelper::embedOrigin($request);
                if ($embedOrigin !== null) {
                    $response->headers->set('Access-Control-Allow-Origin', $embedOrigin);
                    CorsHelper::addVaryOrigin($response);
                }
            } else {
                $response->headers->remove('Access-Control-Allow-Origin');
            }

            $methods = config('cors.allowed_methods');
            $headers = config('cors.allowed_headers');
            $response->headers->set('Access-Control-Allow-Methods', $this->headerList($methods, 'GET, OPTIONS'));
            $response->headers->set('Access-Control-Allow-Headers', $this->headerList($headers, 'Content-Type'));

            return $response;
        }

        $origin = $request->headers->get('Origin');
        $allowedOrigin = CorsHelper::allowedOrigin(is_string($origin) ? $origin : null);
        if ($allowedOrigin === null) {
            return $response;
        }

        $response->headers->set('Access-Control-Allow-Origin', $allowedOrigin);
        CorsHelper::addVaryOrigin($response);

        $methods = config('cors.allowed_methods');
        $headers = config('cors.allowed_headers');
        $response->headers->set('Access-Control-Allow-Methods', $this->headerList($methods, 'GET, OPTIONS'));
        $response->headers->set('Access-Control-Allow-Headers', $this->headerList($headers, 'Content-Type'));

        if (config('cors.allow_credentials') === true) {
            $response->headers->set('Access-Control-Allow-Credentials', 'true');
        }

        return $response;
    }

    /**
     * Wandelt eine konfigurierte Liste in einen Headerwert um.
     *
     * @param  mixed  $values  Konfigurierte Liste oder alternatives Format.
     * @param  string  $fallback  Headerwert, wenn keine gültigen Einträge vorliegen.
     * @return string Kommagetrennte Headerwerte.
     */
    private function headerList(mixed $values, string $fallback): string
    {
        if (is_string($values) && $values !== '') {
            return $values;
        }

        if (! is_array($values)) {
            return $fallback;
        }

        $parts = [];
        foreach ($values as $value) {
            if (is_string($value) && $value !== '') {
                $parts[] = $value;
            }
        }

        return $parts === [] ? $fallback : implode(', ', $parts);
    }
}
