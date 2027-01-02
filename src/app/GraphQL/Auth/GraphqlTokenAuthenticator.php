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

use App\Models\OAuthAccessToken;
use App\Models\OAuthClient;
use App\Models\Organization;
use App\Models\People\User;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Authentifiziert GraphQL-Anfragen gegen OAuth-Access-Tokens und begrenzte persönliche Tokens.
 *
 * Legacy-`api_token`, Wildcard-Tokens und Calendar-Feed-Tokens werden für die
 * externe GraphQL-API bewusst nicht akzeptiert.
 */
final class GraphqlTokenAuthenticator
{
    /**
     * Löst einen Bearer-Wert in einen frischen GraphQL-Authentifizierungskontext auf.
     *
     * @param  string|null  $bearerToken  Bearer-Wert aus dem Authorization-Header.
     * @return GraphqlAuthContext|null Kontext oder null bei ungültigem, abgelaufenem oder gesperrtem Zugang.
     */
    public function authenticate(?string $bearerToken): ?GraphqlAuthContext
    {
        if (! is_string($bearerToken) || trim($bearerToken) === '') {
            return null;
        }
        $token = trim($bearerToken);

        $oauthContext = $this->authenticateOAuth($token);
        if ($oauthContext instanceof GraphqlAuthContext) {
            return $oauthContext;
        }

        return $this->authenticatePersonal($token);
    }

    /**
     * Prüft ein OAuth-Access-Token samt Client-, Benutzer- und Organisationsstatus.
     */
    private function authenticateOAuth(string $token): ?GraphqlAuthContext
    {
        $accessToken = OAuthAccessToken::query()
            ->where('token_hash', hash('sha256', $token))
            ->with(['client', 'user', 'organization'])
            ->first();

        return $accessToken instanceof OAuthAccessToken
            ? $this->resolveOAuthAccessToken($accessToken)
            : null;
    }

    /**
     * Löst ein geladenes OAuth-Access-Token in einen gültigen GraphQL-Kontext auf.
     *
     * Dieselbe Prüfung wird für die Authentifizierung und für die ehrliche
     * Aktivitätsauskunft des Introspection-Endpunkts verwendet.
     */
    public function resolveOAuthAccessToken(OAuthAccessToken $accessToken): ?GraphqlAuthContext
    {
        if (! $accessToken->isUsable()) {
            return null;
        }
        $accessToken->loadMissing(['client', 'user', 'organization']);
        $client = $accessToken->client;
        if (! $client instanceof OAuthClient || ! $client->isUsable()) {
            return null;
        }
        $scopes = GraphqlScope::knownScopes($accessToken->scopes);
        if ($scopes === []) {
            return null;
        }
        $clientScopes = GraphqlScope::knownScopes($client->allowedScopes());
        $effectiveScopes = [];
        foreach ($scopes as $scope) {
            if (in_array($scope, $clientScopes, true)) {
                $effectiveScopes[] = $scope;
            }
        }
        if ($effectiveScopes === []) {
            return null;
        }
        $tokenId = $accessToken->getKey();
        $id = is_int($tokenId) || is_string($tokenId) ? (int) $tokenId : null;

        if ($accessToken->user_id !== null) {
            if ($accessToken->organization_id !== null || $client->organization_id !== null) {
                return null;
            }
            $user = $accessToken->user;
            if (! $user instanceof User
                || ! $user->isOfficialUser
                || $user->isLocked
                || ($user->two_factor_recovery_required_at ?? '') !== '') {
                return null;
            }

            return new GraphqlAuthContext(
                'oauth_access',
                $id,
                $user,
                $client,
                null,
                $effectiveScopes,
            );
        }

        if ($accessToken->organization_id === null || $client->organization_id !== $accessToken->organization_id) {
            return null;
        }
        $organization = $accessToken->organization;
        if (! $organization instanceof Organization) {
            return null;
        }
        $context = new GraphqlAuthContext(
            'oauth_access',
            $id,
            null,
            $client,
            $organization,
            $effectiveScopes,
        );

        return $context->organizationIsActive() ? $context : null;
    }

    /**
     * Prüft ein persönliches Sanctum-Token mit explizit begrenzten Lesescopes.
     */
    private function authenticatePersonal(string $token): ?GraphqlAuthContext
    {
        $personal = PersonalAccessToken::findToken($token);
        if (! $personal instanceof PersonalAccessToken) {
            return null;
        }
        $expiresAt = $personal->expires_at;
        if ($expiresAt !== null && $expiresAt->isPast()) {
            return null;
        }
        $abilities = $personal->abilities;
        if (! is_array($abilities) || $abilities === []) {
            return null;
        }
        $rawAbilities = [];
        foreach ($abilities as $ability) {
            if (! is_string($ability)) {
                return null;
            }
            $rawAbilities[] = $ability;
        }
        if (in_array('*', $rawAbilities, true)
            || in_array('calendar:feed', $rawAbilities, true)
            || ! GraphqlScope::allAreKnown($rawAbilities)) {
            return null;
        }
        $scopes = GraphqlScope::knownScopes($rawAbilities);
        if ($scopes === []) {
            return null;
        }
        $tokenable = $personal->tokenable;
        if (! $tokenable instanceof User
            || ! $tokenable->isOfficialUser
            || $tokenable->isLocked
            || ($tokenable->two_factor_recovery_required_at ?? '') !== '') {
            return null;
        }
        $id = $personal->getKey();

        return new GraphqlAuthContext(
            'personal_access',
            is_int($id) || is_string($id) ? (int) $id : null,
            $tokenable,
            null,
            null,
            $scopes,
        );
    }
}
