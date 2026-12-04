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
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sendet die konfigurierte CSP für HTML-Antworten im Melde- oder Erzwingungsmodus.
 */
class ContentSecurityPolicyReportOnly
{
    /** Platzhalter für die aus der Anfrage berechnete Soketi-Browser-Origin. */
    private const WEBSOCKET_PLACEHOLDER = '{websocket}';

    /** Platzhalter für die pro Antwort erzeugte Nonce für Inline-Skripte und -Styles. */
    private const NONCE_PLACEHOLDER = '{nonce}';

    /** Platzhalter für die HTTP-Origin des Vite-Entwicklungsservers. */
    private const VITE_PLACEHOLDER = '{vite}';

    /** Platzhalter für die WebSocket-Origin des Vite-Entwicklungsservers. */
    private const VITE_HMR_PLACEHOLDER = '{vite-hmr}';

    /** Öffentliche Pfade, die bewusst in fremden Seiten eingebettet werden. */
    private const FRAMEABLE_PATHS = [
        'services/embed/*',
        'user/embed/*',
        'mitfeiern/*',
        'report/*/embed',
    ];

    /** Einbettungspfade mit benutzerdefinierten externen Audioquellen. */
    private const EXTERNAL_MEDIA_PATHS = [
        'services/embed/*',
        'report/*/embed',
    ];

    /**
     * Ergänzt HTML-Antworten um die CSP aus `config/csp.php`.
     *
     * Die Nonce wird vor dem Rendern erzeugt und an alle Views gegeben, damit
     * Inline-Skripte und Inline-Styles an der Ursache freigegeben werden können.
     * Zusätzlich erhält Vite die Nonce: Seine Tags laden im Entwicklungsmodus
     * von einer gesonderten Origin und werden über die Nonce statt über eine
     * Host-Origin freigegeben.
     *
     * @param  Request  $request  Eingehende HTTP-Anfrage
     * @param  Closure(Request): Response  $next  Nächste Middleware
     *
     * @param-immediately-invoked-callable $next Middleware wird in dieser Methode direkt aufgerufen
     *
     * @return Response HTTP-Antwort mit CSP-Header
     */
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(16));
        View::share('cspNonce', $nonce);
        Vite::useCspNonce($nonce);

        $response = $next($request);
        $contentType = $response->headers->get('Content-Type', '');

        if (! is_string($contentType) || ! str_starts_with(strtolower($contentType), 'text/html')) {
            return $response;
        }

        $header = config('csp.enforce') === true
            ? 'Content-Security-Policy'
            : 'Content-Security-Policy-Report-Only';

        $response->headers->set($header, implode('; ', $this->buildDirectives($request, $nonce)));

        return $response;
    }

    /**
     * Baut die CSP-Direktiven aus Konfiguration, Anfrage und Nonce.
     *
     * @param  Request  $request  Anfrage zur Ermittlung der Soketi-Origin und Einbettungsausnahmen
     * @param  string  $nonce  Nonce dieser Antwort
     * @return list<string> Vollständige Direktiven ohne Header-Präfix
     */
    private function buildDirectives(Request $request, string $nonce): array
    {
        $configuredSources = config('csp.sources');
        $sources = is_array($configuredSources) ? $configuredSources : [];
        $websocketSource = $this->websocketSource($request);
        $skip = [];

        if ($request->is(...self::FRAMEABLE_PATHS)) {
            $skip[] = 'frame-ancestors';
        }

        if ($request->is(...self::EXTERNAL_MEDIA_PATHS)) {
            $skip[] = 'media-src';
        }

        $directives = [];
        foreach ($sources as $directive => $values) {
            if (! is_string($directive) || ! is_array($values) || in_array($directive, $skip, true)) {
                continue;
            }

            /** @var string[] $mapped */
            $mapped = [];
            foreach ($values as $value) {
                if (! is_string($value)) {
                    continue;
                }

                $resolved = match ($value) {
                    self::WEBSOCKET_PLACEHOLDER => $websocketSource,
                    self::NONCE_PLACEHOLDER => "'nonce-{$nonce}'",
                    self::VITE_PLACEHOLDER => $this->viteSource('http'),
                    self::VITE_HMR_PLACEHOLDER => $this->viteSource('ws'),
                    default => $value,
                };

                if ($resolved !== '') {
                    $mapped[] = $resolved;
                }
            }

            if ($mapped !== []) {
                $directives[] = $directive.' '.implode(' ', $mapped);
            }
        }

        $reportUri = config('csp.report_uri');
        $directives[] = 'report-uri '.(is_string($reportUri) && $reportUri !== '' ? $reportUri : '/csp-report');

        return $directives;
    }

    /**
     * Ermittelt die Browser-Origin des konfigurierten Soketi-Dienstes.
     *
     * @param  Request  $request  Anfrage mit dem öffentlich erreichbaren Host
     * @return string WebSocket-Origin mit Schema, Host und Port
     */
    private function websocketSource(Request $request): string
    {
        $configuredPort = config('broadcasting.connections.pusher.options.client_port', 0);
        $port = is_numeric($configuredPort) ? (int) $configuredPort : 0;
        $scheme = config('broadcasting.connections.pusher.options.scheme') === 'https' ? 'wss' : 'ws';
        $host = $request->getHost();

        return $port > 0 ? "{$scheme}://{$host}:{$port}" : "{$scheme}://{$host}";
    }

    /**
     * Ermittelt die Browser-Origin des Vite-Entwicklungsservers aus dem Hot-File.
     *
     * Die Origin wird für Assets als `http(s)://` und für den HMR-WebSocket als
     * `ws(s)://` ausgegeben. Ohne aktiven Entwicklungsserver bleibt der
     * Platzhalter leer und wird aus der Policy entfernt, damit
     * Produktionsantworten unverändert bleiben.
     *
     * @param  string  $scheme  Gewünschtes Schema (`http` oder `ws`)
     * @return string Origin des Entwicklungsservers oder leerer String
     */
    private function viteSource(string $scheme): string
    {
        if (! Vite::isRunningHot()) {
            return '';
        }

        $hotFile = Vite::hotFile();
        if (! is_string($hotFile) || ! is_readable($hotFile)) {
            return '';
        }

        $contents = file_get_contents($hotFile);
        if (! is_string($contents)) {
            return '';
        }

        $url = parse_url(trim($contents));
        if (! is_array($url) || ! isset($url['host'])) {
            return '';
        }

        $secure = ($url['scheme'] ?? '') === 'https';
        $resolvedScheme = $scheme === 'ws' ? ($secure ? 'wss' : 'ws') : ($secure ? 'https' : 'http');
        $port = isset($url['port']) ? ':'.$url['port'] : '';

        return "{$resolvedScheme}://{$url['host']}{$port}";
    }
}
