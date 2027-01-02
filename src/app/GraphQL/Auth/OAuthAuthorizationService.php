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

namespace App\GraphQL\Auth;

use App\Models\OAuthAuthorizationCode;
use App\Models\OAuthClient;
use App\Models\People\User;
use App\Services\SecurityEventLogger;

/**
 * Validiert Authorization-Code-Anfragen mit PKCE und stellt kurzlebige Codes aus.
 */
final class OAuthAuthorizationService
{
    /**
     * Erzeugt den Dienst mit sicherer Protokollierung.
     */
    public function __construct(private readonly SecurityEventLogger $audit) {}

    /**
     * Validiert die Parameter der Autorisierungsseite.
     *
     * @param  array<string, mixed>  $parameters  Query- oder Formularparameter.
     */
    public function validateRequest(array $parameters): AuthorizationRequestData
    {
        $clientId = $this->stringParameter($parameters, 'client_id');
        $state = $this->optionalStringParameter($parameters, 'state');
        $client = $clientId === null
            ? null
            : OAuthClient::query()->where('client_id', $clientId)->first();
        if (! $client instanceof OAuthClient || ! $client->isUsable()) {
            throw new OAuthError(OAuthError::INVALID_REQUEST, 'Unbekannter oder gesperrter Client.');
        }
        if (! $client->allowsGrantType(OAuthClientService::GRANT_AUTHORIZATION_CODE)
            || $client->organization_id !== null) {
            throw new OAuthError(
                OAuthError::UNAUTHORIZED_CLIENT,
                'Dieser Client darf keine delegierten Benutzerzugriffe anfordern.',
                400,
                null,
                $state,
            );
        }
        $redirectUri = $this->stringParameter($parameters, 'redirect_uri');
        if ($redirectUri === null || ! in_array($redirectUri, $client->allowedRedirectUris(), true)) {
            throw new OAuthError(OAuthError::INVALID_REQUEST, 'Redirect-URI ist nicht registriert.');
        }
        $responseType = $this->stringParameter($parameters, 'response_type');
        if ($responseType !== 'code') {
            throw new OAuthError(
                OAuthError::INVALID_REQUEST,
                'Nur Authorization Code mit PKCE wird unterstützt.',
                400,
                $redirectUri,
                $state,
            );
        }
        $challenge = $this->stringParameter($parameters, 'code_challenge');
        $method = $this->stringParameter($parameters, 'code_challenge_method');
        if ($challenge === null
            || $method !== 'S256'
            || preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $challenge) !== 1) {
            throw new OAuthError(
                OAuthError::INVALID_REQUEST,
                'PKCE mit S256 ist erforderlich.',
                400,
                $redirectUri,
                $state,
            );
        }
        $scopeParameter = $this->stringParameter($parameters, 'scope');
        if ($scopeParameter === null) {
            throw new OAuthError(
                OAuthError::INVALID_SCOPE,
                'Mindestens ein Lesescope ist erforderlich.',
                400,
                $redirectUri,
                $state,
            );
        }
        $requested = preg_split('/\s+/', trim($scopeParameter)) ?: [];
        $scopes = [];
        $allowed = $client->allowedScopes();
        foreach ($requested as $scope) {
            if ($scope === '') {
                continue;
            }
            if (! in_array($scope, $allowed, true) || GraphqlScope::tryFrom($scope) === null) {
                throw new OAuthError(
                    OAuthError::INVALID_SCOPE,
                    'Ein angeforderter Scope ist nicht zulässig.',
                    400,
                    $redirectUri,
                    $state,
                );
            }
            $scopes[$scope] = true;
        }
        if ($scopes === []) {
            throw new OAuthError(
                OAuthError::INVALID_SCOPE,
                'Mindestens ein Lesescope ist erforderlich.',
                400,
                $redirectUri,
                $state,
            );
        }

        return new AuthorizationRequestData(
            client: $client,
            redirectUri: $redirectUri,
            scopes: array_keys($scopes),
            state: $state,
            codeChallenge: $challenge,
            codeChallengeMethod: $method,
        );
    }

    /**
     * Erzeugt einen kurzlebigen Autorisierungscode für die bestätigte Anfrage.
     */
    public function issueCode(AuthorizationRequestData $request, User $user): string
    {
        if (! $user->isOfficialUser
            || $user->isLocked
            || ($user->two_factor_recovery_required_at ?? '') !== '') {
            throw new OAuthError(
                OAuthError::ACCESS_DENIED,
                'Dieses Konto ist nicht berechtigt.',
                403,
                $request->redirectUri,
                $request->state,
            );
        }
        $ttl = config('oauth.authorization_code_ttl_seconds', 300);
        $seconds = is_numeric($ttl) ? max(30, (int) $ttl) : 300;
        $rawCode = 'pp_ac_'.bin2hex(random_bytes(32));
        OAuthAuthorizationCode::query()->create([
            'code_hash' => hash('sha256', $rawCode),
            'oauth_client_id' => $request->client->getKey(),
            'user_id' => $user->getKey(),
            'redirect_uri' => $request->redirectUri,
            'scopes' => $request->scopes,
            'code_challenge' => $request->codeChallenge,
            'code_challenge_method' => $request->codeChallengeMethod,
            'expires_at' => now()->addSeconds($seconds),
        ]);
        $this->audit->log(
            SecurityEventLogger::EVENT_OAUTH_TOKEN_ISSUED,
            SecurityEventLogger::OUTCOME_SUCCESS,
            [
                'actor_ref' => $this->audit->pseudonymousReference('actor', $this->keyString($user->getKey())),
                'client_ref' => $this->audit->pseudonymousReference(
                    'client',
                    (string) $request->client->client_id,
                ),
                'mechanism' => SecurityEventLogger::MECHANISM_OAUTH,
                'reason' => 'authorization_code',
            ],
        );

        return $rawCode;
    }

    /**
     * Erzeugt eine Redirect-URL für eine Freigabe- oder Ablehnungsantwort.
     *
     * @param  array<string, string>  $query  Zusätzliche Query-Parameter.
     */
    public function redirectUrl(string $redirectUri, array $query): string
    {
        $separator = str_contains($redirectUri, '?') ? '&' : '?';

        return $redirectUri.$separator.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Protokolliert eine ausdrückliche Ablehnung durch die angemeldete Person.
     */
    public function logAuthorizationDenied(AuthorizationRequestData $request, User $user): void
    {
        $this->audit->log(
            SecurityEventLogger::EVENT_OAUTH_AUTHORIZATION_FAILED,
            SecurityEventLogger::OUTCOME_BLOCKED,
            [
                'actor_ref' => $this->audit->pseudonymousReference('actor', $this->keyString($user->getKey())),
                'client_ref' => $this->audit->pseudonymousReference(
                    'client',
                    (string) $request->client->client_id,
                ),
                'mechanism' => SecurityEventLogger::MECHANISM_OAUTH,
                'reason' => OAuthError::ACCESS_DENIED,
                'status' => 302,
            ],
        );
    }

    /**
     * Protokolliert eine abgelehnte Autorisierungsanfrage ohne vertrauliche Parameter.
     */
    public function logAuthorizationFailure(OAuthError $error, ?string $clientId = null): void
    {
        $this->audit->log(
            SecurityEventLogger::EVENT_OAUTH_AUTHORIZATION_FAILED,
            SecurityEventLogger::OUTCOME_BLOCKED,
            [
                'client_ref' => $clientId !== null
                    ? $this->audit->pseudonymousReference('client', $clientId)
                    : null,
                'mechanism' => SecurityEventLogger::MECHANISM_OAUTH,
                'reason' => $error->error,
                'status' => $error->httpStatus,
            ],
        );
    }

    /**
     * Wandelt eine skalare Kennung sicher in Text um.
     */
    private function keyString(mixed $value): string
    {
        return is_int($value) || is_string($value) ? (string) $value : '';
    }

    /**
     * Liest einen nichtleeren Textparameter.
     *
     * @param  array<string, mixed>  $parameters  Parameterliste.
     */
    private function stringParameter(array $parameters, string $key): ?string
    {
        $value = $parameters[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * Liest einen optionalen Textparameter.
     *
     * @param  array<string, mixed>  $parameters  Parameterliste.
     */
    private function optionalStringParameter(array $parameters, string $key): ?string
    {
        $value = $parameters[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
