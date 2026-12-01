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

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sendet eine zunächst nicht erzwingende CSP zur Erfassung benötigter Quellen.
 */
class ContentSecurityPolicyReportOnly
{
    /**
     * Ergänzt HTML-Antworten um eine CSP im Report-Only-Modus.
     *
     * @param  Request  $request  Eingehende HTTP-Anfrage
     * @param  Closure(Request): Response  $next  Nächste Middleware
     * @return Response HTTP-Antwort mit CSP-Report-Only-Header
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $contentType = $response->headers->get('Content-Type', '');

        if (! is_string($contentType) || ! str_starts_with(strtolower($contentType), 'text/html')) {
            return $response;
        }

        $host = $request->getHost();
        $configuredPort = config('broadcasting.connections.pusher.options.client_port', 0);
        $port = is_numeric($configuredPort) ? (int) $configuredPort : 0;
        $scheme = config('broadcasting.connections.pusher.options.scheme') === 'https' ? 'wss' : 'ws';
        $websocketSource = $port > 0 ? "{$scheme}://{$host}:{$port}" : "{$scheme}://{$host}";
        $policy = [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            "object-src 'none'",
            "script-src 'self' https://cdnjs.cloudflare.com https://cdn.datatables.net https://cdn.jsdelivr.net https://code.jquery.com https://maxcdn.bootstrapcdn.com https://use.fontawesome.com https://www.google.com https://www.gstatic.com https://matomo.pfarrplaner.de",
            "style-src 'self' https://cdnjs.cloudflare.com https://cdn.datatables.net https://cdn.jsdelivr.net https://code.ionicframework.com https://maxcdn.bootstrapcdn.com https://use.fontawesome.com",
            "style-src-attr 'unsafe-inline'",
            "img-src 'self' data: blob: https://backend.online-geplant.de https://wochenspruch.pfarr.tools https://www.kirchenjahr-evangelisch.de https://www.pfarrplaner.de https://www.youtube.com https://i.ytimg.com https://img.youtube.com",
            "font-src 'self' data: https://cdnjs.cloudflare.com https://code.ionicframework.com https://maxcdn.bootstrapcdn.com https://use.fontawesome.com",
            "connect-src 'self' {$websocketSource} https://matomo.pfarrplaner.de https://www.google.com https://www.recaptcha.net",
            "frame-src 'self' https://www.google.com https://www.recaptcha.net https://www.youtube.com https://www.youtube-nocookie.com",
            "media-src 'self' data: blob:",
            "worker-src 'self' blob:",
            'report-uri /csp-report',
        ];

        $response->headers->set('Content-Security-Policy-Report-Only', implode('; ', $policy));

        return $response;
    }
}
