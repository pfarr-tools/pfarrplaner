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
    public function query(Request $request, GraphqlQueryProcessor $processor): JsonResponse
    {
        $auth = $request->attributes->get(AuthenticateGraphqlToken::REQUEST_ATTRIBUTE);
        if (! $auth instanceof GraphqlAuthContext) {
            return $this->errorResponse(401, 'UNAUTHENTICATED', 'Nicht authentifiziert.');
        }
        if (! $request->isMethod('POST')) {
            return $this->errorResponse(405, 'METHOD_NOT_ALLOWED', 'Nur POST ist zulässig.');
        }
        $content = $request->getContent();
        try {
            $payload = json_decode($content, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->errorResponse(400, 'INVALID_REQUEST', 'Ungültiger JSON-Anfragekörper.');
        }
        if (! is_array($payload)) {
            return $this->errorResponse(400, 'INVALID_REQUEST', 'Ungültiger JSON-Anfragekörper.');
        }
        $query = $payload['query'] ?? null;
        $operationName = $payload['operationName'] ?? null;
        $variables = $payload['variables'] ?? null;
        if (! is_string($query) || $query === '') {
            return $this->errorResponse(400, 'INVALID_REQUEST', 'Das Feld query ist erforderlich.');
        }
        if ($operationName !== null && ! is_string($operationName)) {
            return $this->errorResponse(400, 'INVALID_REQUEST', 'operationName muss eine Zeichenkette sein.');
        }
        if ($variables !== null && ! is_array($variables)) {
            return $this->errorResponse(400, 'INVALID_REQUEST', 'variables muss ein Objekt sein.');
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
