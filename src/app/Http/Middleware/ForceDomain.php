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

use App\Http\Middleware\Concerns\EnforcesBrowserSecurityHeaders;
use Closure;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

/**
 * Prüft die Applikationsdomain und wendet globale Browser-Schutzheader an.
 *
 * Die Middleware ist global registriert und überschreibt handle() vollständig;
 * die veraltete Laravel-Basisklasse VerifyCsrfToken wurde durch
 * PreventRequestForgery ersetzt.
 */
class ForceDomain extends Middleware
{
    use EnforcesBrowserSecurityHeaders;

    /**
     * Prüft Domain und HTTP-Methode und ergänzt die Antwort um Schutzheader.
     *
     * @param  Request  $request  Eingehende HTTP-Anfrage.
     * @param  Closure(Request): Response  $next  Nächste Middleware.
     *
     * @param-immediately-invoked-callable $next Middleware wird in dieser Methode direkt aufgerufen
     *
     * @return mixed HTTP-Antwort mit den globalen Sicherheitsheadern.
     *
     * @throws MethodNotAllowedHttpException Bei einer blockierten TRACE-Anfrage.
     */
    public function handle($request, Closure $next)
    {
        /** @var Request $typedRequest */
        $typedRequest = $request;
        $this->rejectTraceMethod($typedRequest);

        if (! app()->environment(['local', 'testing', 'dusk'])) {
            $appUrl = config('app.url');
            $host = parse_url(is_string($appUrl) ? $appUrl : '', PHP_URL_HOST);
            if (! is_string($host) || $host === '127.0.0.1') {
                abort(403);
            }
            $requestHost = $request->server->getHeaders()['HOST'] ?? '';
            if (! is_string($requestHost) || $host !== $requestHost) {
                abort(403);
            }
        }

        /** @var Response $response */
        $response = $next($typedRequest);

        return $this->applySecurityHeaders($typedRequest, $response);
    }
}
