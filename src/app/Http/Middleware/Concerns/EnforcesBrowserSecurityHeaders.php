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

namespace App\Http\Middleware\Concerns;

use App\Http\CORS;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

/**
 * Ergänzt globale Browser-Schutzheader und begrenzt CORS-Antworten.
 *
 * Vorhandene Header sensitiver Endpunkte bleiben erhalten; die Policy wird
 * nur gesetzt, wenn die Anwendung noch keinen eigenen Wert geliefert hat.
 */
trait EnforcesBrowserSecurityHeaders
{
    /** Erlaubte Werte für die globale Referrer-Policy. */
    private const REFERRER_POLICIES = [
        'no-referrer',
        'no-referrer-when-downgrade',
        'origin',
        'origin-when-cross-origin',
        'same-origin',
        'strict-origin',
        'strict-origin-when-cross-origin',
        'unsafe-url',
    ];

    /** Sicherer Standard, wenn die Konfiguration ungültig ist. */
    private const DEFAULT_REFERRER_POLICY = 'strict-origin-when-cross-origin';

    /** Methoden, die für HTTP-TRACE-Antworten im Allow-Header genannt werden. */
    private const ALLOWED_METHODS = 'GET, HEAD, POST, PUT, PATCH, DELETE, OPTIONS';

    /**
     * Weist TRACE-Anfragen ab, solange die Konfiguration den Schutz aktiviert.
     *
     * @param  Request  $request  Eingehende Anfrage.
     *
     * @throws MethodNotAllowedHttpException Bei einer TRACE-Anfrage.
     */
    public function rejectTraceMethod(Request $request): void
    {
        if (config('security.block_trace_methods') !== true || ! $request->isMethod('TRACE')) {
            return;
        }

        throw new MethodNotAllowedHttpException(explode(', ', self::ALLOWED_METHODS));
    }

    /**
     * Ergänzt eine Antwort um Referrer-Policy, HSTS und die passende CORS-Policy.
     *
     * @param  Request  $request  Eingehende Anfrage zur Bestimmung von HTTPS und Origin.
     * @param  Response  $response  Antwort, deren Header ergänzt werden.
     * @return Response Antwort mit den globalen Sicherheitsheadern.
     */
    public function applySecurityHeaders(Request $request, Response $response): Response
    {
        if (! $response->headers->has('Referrer-Policy')) {
            $policy = config('security.referrer_policy');
            $response->headers->set(
                'Referrer-Policy',
                is_string($policy) && in_array($policy, self::REFERRER_POLICIES, true)
                    ? $policy
                    : self::DEFAULT_REFERRER_POLICY
            );
        }

        if (
            config('security.hsts.enabled') === true
            && $request->isSecure()
            && ! $response->headers->has('Strict-Transport-Security')
        ) {
            $response->headers->set('Strict-Transport-Security', $this->hstsHeaderValue());
        }

        return $this->enforceCorsAllowlist($request, $response);
    }

    /**
     * Erzeugt den HSTS-Wert aus der Konfiguration.
     *
     * @return string HSTS-Headerwert mit `includeSubDomains`, sofern aktiviert.
     */
    private function hstsHeaderValue(): string
    {
        $maxAge = config('security.hsts.max_age', 31536000);
        $maxAge = is_numeric($maxAge) ? max(1, (int) $maxAge) : 31536000;

        $value = 'max-age='.$maxAge;
        if (config('security.hsts.include_subdomains') === true) {
            $value .= '; includeSubDomains';
        }
        if (config('security.hsts.preload') === true) {
            $value .= '; preload';
        }

        return $value;
    }

    /**
     * Entfernt nicht erlaubte CORS-Header; Embed-Routen behalten ihre Link-Origin.
     *
     * @param  Request  $request  Anfrage mit dem Origin-Header.
     * @param  Response  $response  Antwort mit möglicherweise gesetzten CORS-Headern.
     * @return Response Antwort mit CORS-Header nach Embed-Ausnahme oder Allowlist.
     */
    private function enforceCorsAllowlist(Request $request, Response $response): Response
    {
        $allowOrigin = $response->headers->get('Access-Control-Allow-Origin');
        if ($allowOrigin === null) {
            return $response;
        }

        if (CORS::isPublicEmbedRequest($request) && CORS::hasEmbedOriginParameter($request)) {
            if (
                $allowOrigin === CORS::embedOrigin($request)
                && CORS::requestMatchesEmbedOrigin($request)
            ) {
                $response->headers->remove('Access-Control-Allow-Credentials');
                CORS::addVaryOrigin($response);

                return $response;
            }

            $response->headers->remove('Access-Control-Allow-Origin');
            $response->headers->remove('Access-Control-Allow-Credentials');

            return $response;
        }

        $origin = $request->headers->get('Origin');
        $allowedOrigin = CORS::allowedOrigin(is_string($origin) ? $origin : null);
        if ($allowedOrigin === null) {
            $response->headers->remove('Access-Control-Allow-Origin');
            $response->headers->remove('Access-Control-Allow-Credentials');

            return $response;
        }

        $response->headers->set('Access-Control-Allow-Origin', $allowedOrigin);
        CORS::addVaryOrigin($response);

        return $response;
    }
}
