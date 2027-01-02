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

namespace App\Http\Controllers\OAuth;

use App\GraphQL\Auth\OAuthClientService;
use App\GraphQL\Auth\OAuthError;
use App\GraphQL\Auth\OAuthTokenService;
use App\GraphQL\Support\GraphqlAuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * OAuth-2.0-Tokenendpunkt für Authorization Code mit PKCE, Refresh und Client Credentials.
 */
final class OAuthTokenController extends Controller
{
    /**
     * Erzeugt den Controller mit sicherem Auditlogger.
     */
    public function __construct(private readonly GraphqlAuditLogger $audit) {}

    /**
     * Verarbeitet Token-Anfragen nach RFC 6749 und liefert keine cachebaren Tokenantworten.
     */
    public function token(Request $request, OAuthTokenService $tokens): JsonResponse
    {
        $clientId = null;
        try {
            [$clientId, $clientSecret, $authMethod] = $this->clientCredentials($request);
            $grantType = $this->bodyString($request, 'grant_type');
            if ($grantType === null || $grantType === '') {
                throw new OAuthError(OAuthError::INVALID_REQUEST, 'grant_type ist erforderlich.');
            }
            $response = match ($grantType) {
                'authorization_code' => $tokens->exchangeAuthorizationCode(
                    $clientId,
                    $clientSecret,
                    $this->bodyString($request, 'code'),
                    $this->bodyString($request, 'redirect_uri'),
                    $this->bodyString($request, 'code_verifier'),
                    $authMethod,
                ),
                'client_credentials' => $tokens->issueClientCredentials(
                    $clientId,
                    $clientSecret,
                    $this->bodyString($request, 'scope'),
                    $authMethod,
                ),
                'refresh_token' => $tokens->refresh(
                    $clientId,
                    $clientSecret,
                    $this->bodyString($request, 'refresh_token'),
                    $this->bodyString($request, 'scope'),
                    $authMethod,
                ),
                default => throw new OAuthError(OAuthError::UNSUPPORTED_GRANT_TYPE, 'Grant-Typ wird nicht unterstützt.'),
            };
        } catch (OAuthError $error) {
            $this->auditFailedClientAuthentication($error, $clientId, 'oauth.token');

            return $this->oauthError($error);
        }

        return new JsonResponse($response->toArray(), 200, [
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Verarbeitet OAuth-Token-Widerrufe nach RFC 7009.
     */
    public function revoke(Request $request, OAuthTokenService $tokens): JsonResponse
    {
        $clientId = null;
        try {
            [$clientId, $clientSecret, $authMethod] = $this->clientCredentials($request);
            $tokens->revoke(
                $clientId,
                $clientSecret,
                $this->bodyString($request, 'token'),
                $this->bodyString($request, 'token_type_hint'),
                $authMethod,
            );
        } catch (OAuthError $error) {
            $this->auditFailedClientAuthentication($error, $clientId, 'oauth.revoke');

            return $this->oauthError($error);
        }

        return new JsonResponse([], 200, [
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Liefert den Aktivstatus eines Tokens für einen authentifizierten Client.
     */
    public function introspect(Request $request, OAuthTokenService $tokens): JsonResponse
    {
        $clientId = null;
        try {
            [$clientId, $clientSecret, $authMethod] = $this->clientCredentials($request);
            $result = $tokens->introspect(
                $clientId,
                $clientSecret,
                $this->bodyString($request, 'token'),
                $authMethod,
            );
        } catch (OAuthError $error) {
            $this->auditFailedClientAuthentication($error, $clientId, 'oauth.introspect');

            return $this->oauthError($error);
        }

        return new JsonResponse($result, 200, [
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Liest Client-ID und Secret ausschließlich aus HTTP Basic oder dem Request-Body.
     *
     * Query-Parameter werden bewusst nicht ausgewertet. Mehrfachauthentifizierung
     * und unpassende Authentifizierungsmethoden werden abgelehnt.
     *
     * @return array{0: string|null, 1: string|null, 2: string}
     */
    private function clientCredentials(Request $request): array
    {
        $header = $request->header('Authorization');
        if (is_string($header) && trim($header) !== '') {
            if (preg_match('/^Basic[ \t]+([A-Za-z0-9+\/=]+)$/i', trim($header), $matches) !== 1) {
                throw new OAuthError(
                    OAuthError::INVALID_CLIENT,
                    'Client ist ungültig.',
                    401,
                    null,
                    null,
                    'malformed_client_authentication',
                );
            }
            $decoded = base64_decode($matches[1], true);
            if (! is_string($decoded) || ! str_contains($decoded, ':')) {
                throw new OAuthError(
                    OAuthError::INVALID_CLIENT,
                    'Client ist ungültig.',
                    401,
                    null,
                    null,
                    'malformed_client_authentication',
                );
            }
            $body = $this->bodyParameters($request);
            if (array_key_exists('client_id', $body) || array_key_exists('client_secret', $body)) {
                throw new OAuthError(
                    OAuthError::INVALID_REQUEST,
                    'Mehr als eine Client-Authentifizierungsmethode ist unzulässig.',
                    400,
                    null,
                    null,
                    'multiple_client_authentication',
                );
            }
            [$id, $secret] = explode(':', $decoded, 2);

            return [urldecode($id), urldecode($secret), OAuthClientService::AUTH_METHOD_BASIC];
        }

        $clientId = $this->bodyString($request, 'client_id');
        $clientSecret = $this->bodyString($request, 'client_secret');

        return [
            $clientId,
            $clientSecret,
            $clientSecret !== null ? OAuthClientService::AUTH_METHOD_POST : OAuthClientService::AUTH_METHOD_NONE,
        ];
    }

    /**
     * Liest die Request-Body-Parameter ohne Query-String aus.
     *
     * @return array<string, mixed>
     */
    private function bodyParameters(Request $request): array
    {
        $values = $request->isJson()
            ? $request->json()->all()
            : $request->request->all();
        $result = [];
        foreach ($values as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }

    /**
     * Liest einen optionalen Stringwert ausschließlich aus dem Request-Body.
     */
    private function bodyString(Request $request, string $key): ?string
    {
        $value = $this->bodyParameters($request)[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Protokolliert fehlgeschlagene Client-Authentifizierungen ohne Secrets.
     */
    private function auditFailedClientAuthentication(OAuthError $error, ?string $clientId, string $route): void
    {
        if ($error->error !== OAuthError::INVALID_CLIENT && $error->auditReason === null) {
            return;
        }
        $this->audit->oauthClientAuthenticationFailed(
            $clientId,
            $error->auditReason ?? 'client_authentication_failed',
            $route,
            $error->httpStatus,
        );
    }

    /**
     * Erzeugt eine nicht cachebare OAuth-Fehlerantwort.
     */
    private function oauthError(OAuthError $error): JsonResponse
    {
        $headers = [
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($error->httpStatus === 401) {
            $headers['WWW-Authenticate'] = 'Basic realm="Pfarrplaner OAuth"';
        }

        return new JsonResponse($error->toArray(), $error->httpStatus, $headers);
    }
}
