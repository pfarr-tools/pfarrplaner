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
     * Verarbeitet eine GraphQL-Leseabfrage mit request-isoliertem Kontext.
     */
    public function query(Request $request, GraphqlQueryProcessor $processor, GraphqlAuditLogger $audit): JsonResponse
    {
        $auth = $request->attributes->get(AuthenticateGraphqlToken::REQUEST_ATTRIBUTE);
        if (! $auth instanceof GraphqlAuthContext) {
            return $this->errorResponse(401, 'UNAUTHENTICATED', 'Nicht authentifiziert.');
        }
        if (! $request->isMethod('POST')) {
            $audit->query($auth, 'blocked', 'method_not_allowed', 405);

            return $this->errorResponse(405, 'METHOD_NOT_ALLOWED', 'Nur POST ist zulässig.');
        }
        $maxPayloadValue = config('graphql.limits.max_payload_bytes', 32768);
        $maxPayload = is_numeric($maxPayloadValue) ? max(1, (int) $maxPayloadValue) : 32768;
        $content = $request->getContent();
        if (strlen($content) > $maxPayload) {
            $audit->query($auth, 'blocked', 'payload_too_large', 413);

            return $this->errorResponse(413, 'PAYLOAD_TOO_LARGE', 'Die Anfrage ist zu groß.');
        }
        try {
            $payload = json_decode($content, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $audit->query($auth, 'blocked', 'invalid_json', 400);

            return $this->errorResponse(400, 'INVALID_REQUEST', 'Ungültiger JSON-Anfragekörper.');
        }
        if (! is_array($payload)) {
            $audit->query($auth, 'blocked', 'invalid_json_structure', 400);

            return $this->errorResponse(400, 'INVALID_REQUEST', 'Ungültiger JSON-Anfragekörper.');
        }
        $query = $payload['query'] ?? null;
        $operationName = $payload['operationName'] ?? null;
        $variables = $payload['variables'] ?? null;
        if (! is_string($query) || $query === '') {
            $audit->query($auth, 'blocked', 'invalid_request', 400);

            return $this->errorResponse(400, 'INVALID_REQUEST', 'Das Feld query ist erforderlich.');
        }
        if ($operationName !== null && ! is_string($operationName)) {
            $audit->query($auth, 'blocked', 'invalid_request', 400);

            return $this->errorResponse(400, 'INVALID_REQUEST', 'operationName muss eine Zeichenkette sein.');
        }
        if ($variables !== null && ! is_array($variables)) {
            $audit->query($auth, 'blocked', 'invalid_request', 400);

            return $this->errorResponse(400, 'INVALID_REQUEST', 'variables muss ein Objekt sein.');
        }
        if ($variables !== null) {
            try {
                $encodedVariables = json_encode($variables, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $audit->query($auth, 'blocked', 'invalid_request', 400);

                return $this->errorResponse(400, 'INVALID_REQUEST', 'variables konnte nicht verarbeitet werden.');
            }
            if (strlen($encodedVariables) > $maxPayload) {
                $audit->query($auth, 'blocked', 'payload_too_large', 413);

                return $this->errorResponse(413, 'PAYLOAD_TOO_LARGE', 'Die Anfrage ist zu groß.');
            }
        }
        /** @var array<string, mixed>|null $typedVariables */
        $typedVariables = $variables === null ? null : $this->stringKeyedArray($variables);
        $context = new GraphqlRequestContext($auth, new GraphqlExecutionGuard);
        $result = $processor->process($query, $operationName, $typedVariables, $context);

        return new JsonResponse($result->body, $result->status, $result->headers + [
            'Cache-Control' => 'no-store, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Erzeugt eine minimalistische Fehlerantwort vor der GraphQL-Ausführung.
     */
    private function errorResponse(int $status, string $code, string $message): JsonResponse
    {
        return new JsonResponse([
            'errors' => [[
                'message' => $message,
                'extensions' => ['code' => $code],
            ]],
        ], $status, [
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
