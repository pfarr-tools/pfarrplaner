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

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use JsonException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nimmt datensparsame CSP-Verstoßberichte entgegen.
 */
class CspReportController extends Controller
{
    /**
     * Validiert und protokolliert ausschließlich bereinigte CSP-Metadaten.
     *
     * @param  Request  $request  CSP-Bericht des Browsers
     * @return Response Leere Antwort für den Browser-Reporter
     */
    public function __invoke(Request $request): Response
    {
        $content = $request->getContent();

        if (strlen($content) > 8192) {
            return response()->noContent(Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        try {
            $payload = json_decode($content, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return response()->noContent();
        }

        if (! is_array($payload)) {
            return response()->noContent();
        }

        $report = $payload['csp-report'] ?? $payload['body'] ?? $payload;
        if (! is_array($report)) {
            return response()->noContent();
        }

        $directive = $report['effective-directive'] ?? $report['effectiveDirective'] ?? null;
        $blockedUri = $report['blocked-uri'] ?? $report['blockedURL'] ?? null;
        if (! is_string($directive) || preg_match('/^[a-z0-9-]{1,64}$/i', $directive) !== 1) {
            return response()->noContent();
        }

        Log::notice('CSP-Verstoß gemeldet', [
            'directive' => strtolower($directive),
            'blocked_origin' => $this->blockedOrigin($blockedUri),
            'document_path_hash' => $this->documentPathHash($report),
            'disposition' => ($report['disposition'] ?? null) === 'enforce' ? 'enforce' : 'report',
        ]);

        return response()->noContent();
    }

    /**
     * Reduziert eine blockierte URL auf ihr Schema und ihren Ursprung.
     *
     * @param  mixed  $blockedUri  Vom Browser gemeldete blockierte Quelle
     * @return string Nicht sensitive Quellenangabe
     */
    private function blockedOrigin(mixed $blockedUri): string
    {
        if (! is_string($blockedUri) || $blockedUri === '') {
            return 'unbekannt';
        }

        if (in_array($blockedUri, ['inline', 'eval', 'self'], true)) {
            return $blockedUri;
        }

        $parts = parse_url($blockedUri);
        if (! is_array($parts)) {
            return 'unbekannt';
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (in_array($scheme, ['data', 'blob'], true)) {
            return $scheme.':';
        }

        $host = $parts['host'] ?? null;
        if (! is_string($host) || preg_match('/^[a-z0-9.-]{1,253}$/i', $host) !== 1) {
            return 'unbekannt';
        }

        $port = isset($parts['port']) ? ':'.(int) $parts['port'] : '';

        return in_array($scheme, ['http', 'https', 'ws', 'wss'], true)
            ? $scheme.'://'.strtolower($host).$port
            : 'unbekannt';
    }

    /**
     * Bildet den Pfad ohne Querystring auf einen stabilen, nicht rückrechenbaren Bezeichner ab.
     *
     * @param  array<mixed>  $report  Browserbericht
     * @return string|null Hash des Pfads ohne potenziell geheime Queryparameter
     */
    private function documentPathHash(array $report): ?string
    {
        $documentUri = $report['document-uri'] ?? $report['documentURL'] ?? null;
        if (! is_string($documentUri)) {
            return null;
        }

        $path = parse_url($documentUri, PHP_URL_PATH);

        return is_string($path) ? substr(hash('sha256', $path), 0, 16) : null;
    }
}
