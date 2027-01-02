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

use App\GraphQL\Auth\OAuthError;
use App\GraphQL\Auth\OAuthTokenService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * OAuth-2.0-Tokenendpunkt für Authorization Code mit PKCE, Refresh und Client Credentials.
 */
final class OAuthTokenController extends Controller
{
    /**
     * Verarbeitet Token-Anfragen nach RFC 6749 und liefert keine cachebaren Tokenantworten.
     */
    public function token(Request $request, OAuthTokenService $tokens): JsonResponse
    {
        [$clientId, $clientSecret] = $this->clientCredentials($request);
        $grantType = $this->inputString($request, 'grant_type');
        try {
            if ($grantType === null || $grantType === '') {
                throw new OAuthError(OAuthError::INVALID_REQUEST, 'grant_type ist erforderlich.');
            }
            $response = match ($grantType) {
                'authorization_code' => $tokens->exchangeAuthorizationCode(
                    $clientId,
                    $clientSecret,
                    $this->inputString($request, 'code'),
                    $this->inputString($request, 'redirect_uri'),
                    $this->inputString($request, 'code_verifier'),
                ),
                'client_credentials' => $tokens->issueClientCredentials(
                    $clientId,
                    $clientSecret,
                    $this->inputString($request, 'scope'),
                ),
                'refresh_token' => $tokens->refresh(
                    $clientId,
                    $clientSecret,
                    $this->inputString($request, 'refresh_token'),
                    $this->inputString($request, 'scope'),
                ),
                default => throw new OAuthError(OAuthError::UNSUPPORTED_GRANT_TYPE, 'Grant-Typ wird nicht unterstützt.'),
            };
        } catch (OAuthError $error) {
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
        [$clientId, $clientSecret] = $this->clientCredentials($request);
        try {
            $tokens->revoke(
                $clientId,
                $clientSecret,
                $this->inputString($request, 'token'),
                $this->inputString($request, 'token_type_hint'),
            );
        } catch (OAuthError $error) {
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
        [$clientId, $clientSecret] = $this->clientCredentials($request);
        try {
            $result = $tokens->introspect(
                $clientId,
                $clientSecret,
                $this->inputString($request, 'token'),
            );
        } catch (OAuthError $error) {
            return $this->oauthError($error);
        }

        return new JsonResponse($result, 200, [
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Liest Client-ID und Secret aus HTTP-Basic oder dem Formular.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function clientCredentials(Request $request): array
    {
        $header = $request->header('Authorization');
        if (is_string($header) && str_starts_with($header, 'Basic ')) {
            $decoded = base64_decode(substr($header, 6), true);
            if (is_string($decoded) && str_contains($decoded, ':')) {
                [$id, $secret] = explode(':', $decoded, 2);

                return [urldecode($id), urldecode($secret)];
            }
        }

        return [$this->inputString($request, 'client_id'), $this->inputString($request, 'client_secret')];
    }

    /**
     * Liest einen optionalen Stringwert aus Formular oder JSON.
     */
    private function inputString(Request $request, string $key): ?string
    {
        $value = $request->input($key);

        return is_string($value) && $value !== '' ? $value : null;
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
