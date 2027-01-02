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

namespace App\Http\Controllers\GraphQL;

use App\GraphQL\Auth\GraphqlAuthContext;
use App\GraphQL\Auth\GraphqlExecutionGuard;
use App\GraphQL\Auth\GraphqlRateLimiter;
use App\GraphQL\Auth\GraphqlRequestContext;
use App\GraphQL\GraphqlQueryProcessor;
use App\GraphQL\Support\GraphqlAuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Middleware\GraphQL\AuthenticateGraphqlToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use JsonException;

/**
 * HTTP-Endpunkt der versionierten externen GraphQL-v1-API.
 *
 * Es werden ausschließlich POST-Anfragen mit JSON-Körper verarbeitet.
 */
final class GraphqlController extends Controller
{
    /**
     * Erzeugt den Controller mit Ratenbegrenzung für ungültige Anfragen.
     */
    public function __construct(private readonly GraphqlRateLimiter $rateLimiter) {}

    /**
     * Verarbeitet eine GraphQL-Leseabfrage mit request-isoliertem Kontext.
     */
    public function query(Request $request, GraphqlQueryProcessor $processor, GraphqlAuditLogger $audit): JsonResponse
    {
        $auth = $request->attributes->get(AuthenticateGraphqlToken::REQUEST_ATTRIBUTE);
        if (! $auth instanceof GraphqlAuthContext) {
            return $this->errorResponse(401, 'UNAUTHENTICATED', 'Nicht authentifiziert.');
        }
        if (! $request->isMethod('POST')) {
            return $this->blockedInvalidRequest(
                $request,
                $auth,
                $audit,
                'method_not_allowed',
                405,
                'METHOD_NOT_ALLOWED',
                'Nur POST ist zulässig.',
            );
        }
        $maxPayloadValue = config('graphql.limits.max_payload_bytes', 32768);
        $maxPayload = is_numeric($maxPayloadValue) ? max(1, (int) $maxPayloadValue) : 32768;
        $content = $request->getContent();
        if (strlen($content) > $maxPayload) {
            return $this->blockedInvalidRequest(
                $request,
                $auth,
                $audit,
                'payload_too_large',
                413,
                'PAYLOAD_TOO_LARGE',
                'Die Anfrage ist zu groß.',
            );
        }
        try {
            $payload = json_decode($content, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->blockedInvalidRequest(
                $request,
                $auth,
                $audit,
                'invalid_json',
                400,
                'INVALID_REQUEST',
                'Ungültiger JSON-Anfragekörper.',
            );
        }
        if (! is_array($payload)) {
            return $this->blockedInvalidRequest(
                $request,
                $auth,
                $audit,
                'invalid_json_structure',
                400,
                'INVALID_REQUEST',
                'Ungültiger JSON-Anfragekörper.',
            );
        }
        $query = $payload['query'] ?? null;
        $operationName = $payload['operationName'] ?? null;
        $variables = $payload['variables'] ?? null;
        if (! is_string($query) || $query === '') {
            return $this->blockedInvalidRequest(
                $request,
                $auth,
                $audit,
                'invalid_request',
                400,
                'INVALID_REQUEST',
                'Das Feld query ist erforderlich.',
            );
        }
        if ($operationName !== null && ! is_string($operationName)) {
            return $this->blockedInvalidRequest(
                $request,
                $auth,
                $audit,
                'invalid_request',
                400,
                'INVALID_REQUEST',
                'operationName muss eine Zeichenkette sein.',
            );
        }
        if ($variables !== null && ! is_array($variables)) {
            return $this->blockedInvalidRequest(
                $request,
                $auth,
                $audit,
                'invalid_request',
                400,
                'INVALID_REQUEST',
                'variables muss ein Objekt sein.',
            );
        }
        if ($variables !== null) {
            try {
                $encodedVariables = json_encode($variables, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                return $this->blockedInvalidRequest(
                    $request,
                    $auth,
                    $audit,
                    'invalid_request',
                    400,
                    'INVALID_REQUEST',
                    'variables konnte nicht verarbeitet werden.',
                );
            }
            if (strlen($encodedVariables) > $maxPayload) {
                return $this->blockedInvalidRequest(
                    $request,
                    $auth,
                    $audit,
                    'payload_too_large',
                    413,
                    'PAYLOAD_TOO_LARGE',
                    'Die Anfrage ist zu groß.',
                );
            }
        }
        /** @var array<string, mixed>|null $typedVariables */
        $typedVariables = $variables === null ? null : $this->stringKeyedArray($variables);
        $context = new GraphqlRequestContext($auth, new GraphqlExecutionGuard, (string) ($request->ip() ?? ''));
        $result = $processor->process($query, $operationName, $typedVariables, $context);

        return new JsonResponse($result->body, $result->status, $result->headers + [
            'Cache-Control' => 'no-store, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Begrenzt und auditiert ungültige GraphQL-Anfragen, ohne wiederholte Warnungen ungebremst zu schreiben.
     */
    private function blockedInvalidRequest(
        Request $request,
        GraphqlAuthContext $auth,
        GraphqlAuditLogger $audit,
        string $reason,
        int $status,
        string $code,
        string $message,
    ): JsonResponse {
        $subject = ($request->ip() ?? '').'|'.$auth->bindingHash();
        $rate = $this->rateLimiter->consumeInvalidAttempt('invalid_request', $subject);
        if ($rate['limited']) {
            return $this->errorResponse(429, 'RATE_LIMITED', 'Zu viele ungültige Anfragen.', [
                'Retry-After' => (string) $rate['retryAfter'],
                'X-RateLimit-Limit' => (string) $rate['limit'],
                'X-RateLimit-Remaining' => '0',
                'X-RateLimit-Reset' => (string) $rate['reset'],
            ]);
        }
        $audit->query($auth, 'blocked', $reason, $status);

        return $this->errorResponse($status, $code, $message);
    }

    /**
     * Erzeugt eine minimalistische Fehlerantwort vor der GraphQL-Ausführung.
     *
     * @param  array<string, string>  $extraHeaders  Zusätzliche Antwortheader.
     */
    private function errorResponse(int $status, string $code, string $message, array $extraHeaders = []): JsonResponse
    {
        return new JsonResponse([
            'errors' => [[
                'message' => $message,
                'extensions' => ['code' => $code],
            ]],
        ], $status, $extraHeaders + [
            'Cache-Control' => 'no-store, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Normalisiert ein dekodiertes JSON-Objekt auf String-Schlüssel.
     *
     * @param  array<array-key, mixed>  $value  Roharray.
     * @return array<string, mixed>
     */
    private function stringKeyedArray(array $value): array
    {
        $result = [];
        foreach ($value as $key => $item) {
            $result[(string) $key] = $item;
        }

        return $result;
    }
}
