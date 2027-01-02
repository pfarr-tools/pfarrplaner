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
use App\Models\OAuthAuthorizationCode;
use App\Models\OAuthClient;
use App\Models\OAuthRefreshToken;
use App\Models\Organization;
use App\Models\People\User;
use App\Services\DocumentDownloadService;
use App\Services\OrganizationAccessService;
use App\Services\SecurityEventLogger;
use Illuminate\Support\Facades\DB;

/**
 * Stellt OAuth-2.0-Tokens aus, rotiert Refresh-Tokens und widerruft Zugänge.
 */
final class OAuthTokenService
{
    /**
     * Erzeugt den Dienst mit Client-, Organisations-, Token- und Auditprüfung.
     */
    public function __construct(
        private readonly OAuthClientService $clients,
        private readonly OrganizationAccessService $organizationAccess,
        private readonly SecurityEventLogger $audit,
        private readonly GraphqlTokenAuthenticator $tokenAuthenticator,
        private readonly DocumentDownloadService $downloads,
    ) {}

    /**
     * Tauscht einen PKCE-geschützten Autorisierungscode in Tokens.
     */
    public function exchangeAuthorizationCode(
        ?string $clientId,
        ?string $clientSecret,
        ?string $code,
        ?string $redirectUri,
        ?string $codeVerifier,
        ?string $authMethod = null,
    ): OAuthTokenResponse {
        $client = $this->authenticatedClient($clientId, $clientSecret, $authMethod);
        $this->requireGrant($client, OAuthClientService::GRANT_AUTHORIZATION_CODE);
        if ($code === null || $code === '' || $redirectUri === null || $redirectUri === '' || $codeVerifier === null) {
            throw new OAuthError(OAuthError::INVALID_REQUEST, 'Code, Redirect-URI und PKCE-Verifier sind erforderlich.');
        }
        if (preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $codeVerifier) !== 1) {
            throw new OAuthError(OAuthError::INVALID_GRANT, 'PKCE-Verifier ist ungültig.');
        }

        /** @var array<string, mixed> $result */
        $result = DB::transaction(function () use ($client, $code, $redirectUri, $codeVerifier): array {
            $stored = OAuthAuthorizationCode::query()
                ->where('code_hash', hash('sha256', $code))
                ->with('user')
                ->lockForUpdate()
                ->first();
            if (! $stored instanceof OAuthAuthorizationCode
                || $stored->oauth_client_id !== $client->getKey()
                || $stored->used_at !== null
                || $stored->revoked_at !== null
                || $stored->expires_at->isPast()) {
                return ['failure' => [
                    'reason' => 'invalid_code',
                    'message' => 'Autorisierungscode ist ungültig oder abgelaufen.',
                ]];
            }
            if (! hash_equals($stored->redirect_uri, $redirectUri)) {
                return ['failure' => [
                    'reason' => 'redirect_uri_mismatch',
                    'message' => 'Redirect-URI stimmt nicht überein.',
                ]];
            }
            $expectedChallenge = rtrim(
                strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'),
                '=',
            );
            if ($stored->code_challenge_method !== 'S256'
                || ! hash_equals($stored->code_challenge, $expectedChallenge)) {
                return ['failure' => [
                    'reason' => 'pkce_verification_failed',
                    'message' => 'PKCE-Prüfung fehlgeschlagen.',
                ]];
            }
            $user = $stored->user;
            if (! $user instanceof User
                || ! $user->isOfficialUser
                || $user->isLocked
                || ($user->two_factor_recovery_required_at ?? '') !== '') {
                return ['failure' => [
                    'reason' => 'account_unavailable',
                    'message' => 'Benutzerkonto ist nicht aktiv.',
                ]];
            }
            $scopes = $this->validScopes($stored->scopes, $client->allowedScopes());
            if ($scopes === []) {
                return ['invalid_scope' => true];
            }
            $stored->forceFill(['used_at' => now()])->save();

            return [
                'response' => $this->issueTokens($client, $user, null, $scopes, true),
                'user' => $user,
                'scopes' => $scopes,
            ];
        }, 5);

        if (isset($result['invalid_scope']) && $result['invalid_scope'] === true) {
            throw new OAuthError(OAuthError::INVALID_SCOPE, 'Keine gültigen Scopes vorhanden.');
        }
        $failure = $result['failure'] ?? null;
        if (is_array($failure)) {
            $reason = is_string($failure['reason'] ?? null) ? $failure['reason'] : 'invalid_code';
            $message = is_string($failure['message'] ?? null)
                ? $failure['message']
                : 'Autorisierungscode ist ungültig oder abgelaufen.';
            $this->logTokenFailure($client, $reason);
            throw new OAuthError(OAuthError::INVALID_GRANT, $message);
        }
        $response = $result['response'] ?? null;
        $user = $result['user'] ?? null;
        $scopes = $result['scopes'] ?? null;
        if (! $response instanceof OAuthTokenResponse
            || ! $user instanceof User
            || ! is_array($scopes)) {
            throw new OAuthError(OAuthError::INVALID_GRANT, 'Autorisierungscode ist ungültig oder abgelaufen.');
        }
        /** @var list<string> $scopeList */
        $scopeList = [];
        foreach ($scopes as $scope) {
            if (is_string($scope)) {
                $scopeList[] = $scope;
            }
        }
        $this->logTokenIssuance($client, $user, null, $scopeList, OAuthClientService::GRANT_AUTHORIZATION_CODE);

        return $response;
    }

    /**
     * Stellt ein kurzlebiges Access-Token für ein organisationsgebundenes Dienstkonto aus.
     */
    public function issueClientCredentials(
        ?string $clientId,
        ?string $clientSecret,
        ?string $scope,
        ?string $authMethod = null,
    ): OAuthTokenResponse {
        $client = $this->authenticatedClient($clientId, $clientSecret, $authMethod);
        $this->requireGrant($client, OAuthClientService::GRANT_CLIENT_CREDENTIALS);
        if ($client->organization_id === null) {
            throw new OAuthError(OAuthError::UNAUTHORIZED_CLIENT, 'Client ist an keine Organisation gebunden.');
        }
        $organization = Organization::query()->find($client->organization_id);
        if (! $organization instanceof Organization || ! $this->organizationAccess->isActive($organization)) {
            throw new OAuthError(OAuthError::UNAUTHORIZED_CLIENT, 'Organisation ist nicht aktiv.');
        }
        $clientScopes = $client->allowedScopes();
        $scopes = $this->requestedScopes($scope, $clientScopes, $clientScopes);
        if ($scopes === []) {
            throw new OAuthError(OAuthError::INVALID_SCOPE, 'Angeforderter Scope ist nicht zulässig.');
        }
        $response = $this->issueTokens($client, null, $organization, $scopes, false);
        $this->logTokenIssuance($client, null, $organization, $scopes, OAuthClientService::GRANT_CLIENT_CREDENTIALS);

        return $response;
    }

    /**
     * Rotiert ein Refresh-Token und erkennt die Wiederverwendung eines bereits verwendeten Tokens.
     */
    public function refresh(
        ?string $clientId,
        ?string $clientSecret,
        ?string $refreshToken,
        ?string $scope,
        ?string $authMethod = null,
    ): OAuthTokenResponse {
        $client = $this->authenticatedClient($clientId, $clientSecret, $authMethod);
        $this->requireGrant($client, OAuthClientService::GRANT_REFRESH_TOKEN);
        if ($refreshToken === null || $refreshToken === '') {
            throw new OAuthError(OAuthError::INVALID_REQUEST, 'Refresh-Token ist erforderlich.');
        }

        /** @var array<string, mixed> $result */
        $result = DB::transaction(function () use ($client, $refreshToken, $scope): array {
            $stored = OAuthRefreshToken::query()
                ->where('token_hash', hash('sha256', $refreshToken))
                ->where('oauth_client_id', $client->getKey())
                ->with('user')
                ->lockForUpdate()
                ->first();
            if (! $stored instanceof OAuthRefreshToken) {
                return ['failure' => [
                    'reason' => 'refresh_token_invalid',
                    'message' => 'Refresh-Token ist ungültig.',
                ]];
            }
            if ($stored->used_at !== null) {
                $this->revokeFamily($stored->family_id);

                return ['reuse' => true];
            }
            if ($stored->revoked_at !== null || $stored->expires_at->isPast()) {
                return ['failure' => [
                    'reason' => 'refresh_token_expired',
                    'message' => 'Refresh-Token ist abgelaufen oder widerrufen.',
                ]];
            }
            $user = $stored->user;
            if (! $user instanceof User
                || ! $user->isOfficialUser
                || $user->isLocked
                || ($user->two_factor_recovery_required_at ?? '') !== '') {
                return ['failure' => [
                    'reason' => 'account_unavailable',
                    'message' => 'Benutzerkonto ist nicht aktiv.',
                ]];
            }
            $originalScopes = $this->validScopes($stored->scopes, $client->allowedScopes());
            $scopes = $this->requestedScopes($scope, $originalScopes, $originalScopes);
            if ($scopes === []) {
                return ['invalid_scope' => true];
            }
            $stored->forceFill([
                'used_at' => now(),
                'revoked_at' => now(),
            ])->save();

            return [
                'response' => $this->issueTokens($client, $user, null, $scopes, true, $stored->family_id),
                'user' => $user,
                'scopes' => $scopes,
            ];
        }, 5);

        if (isset($result['reuse']) && $result['reuse'] === true) {
            $this->logTokenFailure($client, 'refresh_token_reuse');
            throw new OAuthError(OAuthError::INVALID_GRANT, 'Refresh-Token wurde bereits verwendet.');
        }
        if (isset($result['invalid_scope']) && $result['invalid_scope'] === true) {
            throw new OAuthError(OAuthError::INVALID_SCOPE, 'Angeforderter Scope ist nicht zulässig.');
        }
        $failure = $result['failure'] ?? null;
        if (is_array($failure)) {
            $reason = is_string($failure['reason'] ?? null) ? $failure['reason'] : 'refresh_token_invalid';
            $message = is_string($failure['message'] ?? null)
                ? $failure['message']
                : 'Refresh-Token ist ungültig.';
            $this->logTokenFailure($client, $reason);
            throw new OAuthError(OAuthError::INVALID_GRANT, $message);
        }
        $response = $result['response'] ?? null;
        $user = $result['user'] ?? null;
        $scopes = $result['scopes'] ?? null;
        if (! $response instanceof OAuthTokenResponse
            || ! $user instanceof User
            || ! is_array($scopes)) {
            throw new OAuthError(OAuthError::INVALID_GRANT, 'Refresh-Token ist ungültig.');
        }
        /** @var list<string> $scopeList */
        $scopeList = [];
        foreach ($scopes as $scope) {
            if (is_string($scope)) {
                $scopeList[] = $scope;
            }
        }
        $this->logTokenIssuance($client, $user, null, $scopeList, OAuthClientService::GRANT_REFRESH_TOKEN);

        return $response;
    }

    /**
     * Widerruft ein Access- oder Refresh-Token des authentifizierten Clients.
     */
    public function revoke(
        ?string $clientId,
        ?string $clientSecret,
        ?string $token,
        ?string $tokenTypeHint = null,
        ?string $authMethod = null,
    ): void {
        $client = $this->authenticatedClient($clientId, $clientSecret, $authMethod);
        if ($token === null || $token === '') {
            return;
        }
        unset($tokenTypeHint);
        $hash = hash('sha256', $token);
        $revoked = false;
        $access = OAuthAccessToken::query()
            ->where('token_hash', $hash)
            ->where('oauth_client_id', $client->getKey())
            ->first();
        if ($access instanceof OAuthAccessToken) {
            $familyId = $access->family_id;
            if (is_string($familyId) && $familyId !== '') {
                $this->revokeFamily($familyId);
            } else {
                $access->forceFill(['revoked_at' => $access->revoked_at ?? now()])->save();
                $accessId = $access->getKey();
                if (is_int($accessId) || is_string($accessId)) {
                    $this->downloads->revokeForOAuthAccessTokenIds([$accessId]);
                }
                if ($access->user_id !== null) {
                    $now = now();
                    OAuthRefreshToken::query()
                        ->where('oauth_client_id', $client->getKey())
                        ->where('user_id', $access->user_id)
                        ->whereNull('revoked_at')
                        ->update(['revoked_at' => $now, 'used_at' => $now]);
                }
            }
            $revoked = true;
        }
        if (! $access instanceof OAuthAccessToken) {
            $refresh = OAuthRefreshToken::query()
                ->where('token_hash', $hash)
                ->where('oauth_client_id', $client->getKey())
                ->first();
            if ($refresh instanceof OAuthRefreshToken) {
                $this->revokeFamily($refresh->family_id);
                $revoked = true;
            }
        }
        if ($revoked) {
            $this->audit->log(
                SecurityEventLogger::EVENT_OAUTH_TOKEN_REVOKED,
                SecurityEventLogger::OUTCOME_SUCCESS,
                [
                    'client_ref' => $this->audit->pseudonymousReference('client', (string) $client->client_id),
                    'mechanism' => SecurityEventLogger::MECHANISM_OAUTH,
                ],
            );
        }
    }

    /**
     * Liefert den aktiven Status eines Tokens für den authentifizierten Client.
     *
     * @return array<string, mixed>
     */
    public function introspect(
        ?string $clientId,
        ?string $clientSecret,
        ?string $token,
        ?string $authMethod = null,
    ): array {
        $client = $this->authenticatedClient($clientId, $clientSecret, $authMethod);
        $inactive = ['active' => false];
        if ($token === null || $token === '') {
            return $inactive;
        }
        $hash = hash('sha256', $token);
        $access = OAuthAccessToken::query()
            ->where('token_hash', $hash)
            ->where('oauth_client_id', $client->getKey())
            ->with(['client', 'user', 'organization'])
            ->first();
        if ($access instanceof OAuthAccessToken) {
            $context = $this->tokenAuthenticator->resolveOAuthAccessToken($access);
            if ($context instanceof GraphqlAuthContext) {
                $subject = $context->user instanceof User
                    ? $this->keyString($context->user->getKey())
                    : ($context->organization instanceof Organization ? $context->organization->uuid : '');

                return [
                    'active' => true,
                    'client_id' => $client->client_id,
                    'sub' => $subject,
                    'scope' => implode(' ', $context->scopeStrings()),
                    'token_type' => 'Bearer',
                    'exp' => $access->expires_at->timestamp,
                ];
            }
        }
        $refresh = OAuthRefreshToken::query()
            ->where('token_hash', $hash)
            ->where('oauth_client_id', $client->getKey())
            ->with(['client', 'user'])
            ->first();
        if ($refresh instanceof OAuthRefreshToken
            && $refresh->used_at === null
            && $refresh->revoked_at === null
            && $refresh->expires_at->isFuture()) {
            $refreshClient = $refresh->client;
            $user = $refresh->user;
            $scopes = $refreshClient instanceof OAuthClient
                ? $this->validScopes($refresh->scopes, $refreshClient->allowedScopes())
                : [];
            if ($refreshClient instanceof OAuthClient
                && $refreshClient->isUsable()
                && $refreshClient->getKey() === $client->getKey()
                && $user instanceof User
                && $user->isOfficialUser
                && ! $user->isLocked
                && ($user->two_factor_recovery_required_at ?? '') === ''
                && $scopes !== []) {
                return [
                    'active' => true,
                    'client_id' => $client->client_id,
                    'sub' => $this->keyString($user->getKey()),
                    'scope' => implode(' ', $scopes),
                    'token_type' => 'refresh_token',
                    'exp' => $refresh->expires_at->timestamp,
                ];
            }
        }

        return $inactive;
    }

    /**
     * Stellt Access- und optional Refresh-Token in einer Transaktion aus.
     *
     * @param  list<string>  $scopes  Gültige Lesescopes.
     */
    private function issueTokens(
        OAuthClient $client,
        ?User $user,
        ?Organization $organization,
        array $scopes,
        bool $withRefresh,
        ?string $familyId = null,
    ): OAuthTokenResponse {
        $family = $familyId !== null && $familyId !== ''
            ? $familyId
            : bin2hex(random_bytes(16));
        $accessTtl = $this->ttlSeconds('oauth.access_token_ttl_seconds', 900);
        $rawAccess = 'pp_at_'.bin2hex(random_bytes(32));
        OAuthAccessToken::query()->create([
            'token_hash' => hash('sha256', $rawAccess),
            'family_id' => $family,
            'oauth_client_id' => $client->getKey(),
            'user_id' => $user?->getKey(),
            'organization_id' => $organization?->getKey(),
            'scopes' => $scopes,
            'expires_at' => now()->addSeconds($accessTtl),
        ]);
        $rawRefresh = null;
        if ($withRefresh && $user instanceof User) {
            $refreshTtl = $this->ttlSeconds('oauth.refresh_token_ttl_seconds', 2592000);
            $rawRefresh = 'pp_rt_'.bin2hex(random_bytes(32));
            OAuthRefreshToken::query()->create([
                'token_hash' => hash('sha256', $rawRefresh),
                'family_id' => $family,
                'oauth_client_id' => $client->getKey(),
                'user_id' => $user->getKey(),
                'scopes' => $scopes,
                'expires_at' => now()->addSeconds($refreshTtl),
            ]);
        }

        return new OAuthTokenResponse($rawAccess, $accessTtl, $rawRefresh, $scopes);
    }

    /**
     * Widerruft alle Access- und Refresh-Tokens einer Token-Familie.
     */
    private function revokeFamily(string $familyId): void
    {
        if ($familyId === '') {
            return;
        }
        $now = now();
        $accessIds = [];
        foreach (OAuthAccessToken::query()->where('family_id', $familyId)->pluck('id') as $accessId) {
            if (is_int($accessId) || is_string($accessId)) {
                $accessIds[] = $accessId;
            }
        }
        OAuthAccessToken::query()
            ->where('family_id', $familyId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => $now]);
        OAuthRefreshToken::query()
            ->where('family_id', $familyId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => $now, 'used_at' => $now]);
        if ($accessIds !== []) {
            $this->downloads->revokeForOAuthAccessTokenIds($accessIds);
        }
    }

    /**
     * Authentifiziert einen Client für einen Token-Endpunktaufruf.
     */
    private function authenticatedClient(
        ?string $clientId,
        ?string $clientSecret,
        ?string $authMethod = null,
    ): OAuthClient {
        if ($clientId === null || $clientId === '') {
            throw new OAuthError(OAuthError::INVALID_REQUEST, 'client_id ist erforderlich.');
        }

        return $this->clients->authenticateClient($clientId, $clientSecret, $authMethod);
    }

    /**
     * Erzwingt den passenden Grant-Typ des Clients.
     */
    private function requireGrant(OAuthClient $client, string $grantType): void
    {
        if (! $client->allowsGrantType($grantType)) {
            throw new OAuthError(OAuthError::UNSUPPORTED_GRANT_TYPE, 'Grant-Typ ist für diesen Client nicht erlaubt.');
        }
    }

    /**
     * Normalisiert angeforderte Scopes gegen die erlaubten Scopes.
     *
     * @param  list<string>  $allowed  Zulässige Scopes.
     * @param  list<string>  $fallback  Standardwerte, wenn kein Scope angefragt wurde.
     * @return list<string>
     */
    private function requestedScopes(?string $scopeParameter, array $allowed, array $fallback): array
    {
        if ($scopeParameter === null || trim($scopeParameter) === '') {
            return $this->validScopes($fallback, $allowed);
        }
        $requested = preg_split('/\s+/', trim($scopeParameter)) ?: [];
        $result = [];
        foreach ($requested as $scope) {
            if ($scope === '') {
                continue;
            }
            if (! in_array($scope, $allowed, true) || GraphqlScope::tryFrom($scope) === null) {
                return [];
            }
            $result[$scope] = true;
        }

        return array_keys($result);
    }

    /**
     * Filtert gültige, erlaubte Lesescopes.
     *
     * @param  mixed  $stored  Gespeicherte Scope-Liste.
     * @param  list<string>  $allowed  Vom Client erlaubte Lesescopes.
     * @return list<string>
     */
    private function validScopes(mixed $stored, array $allowed): array
    {
        if (! is_array($stored)) {
            return [];
        }
        $result = [];
        foreach ($stored as $scope) {
            if (is_string($scope)
                && in_array($scope, $allowed, true)
                && GraphqlScope::tryFrom($scope) !== null) {
                $result[$scope] = true;
            }
        }

        return array_keys($result);
    }

    /**
     * Liest eine positive Token-Lebensdauer aus der Konfiguration.
     */
    private function ttlSeconds(string $key, int $fallback): int
    {
        $value = config($key, $fallback);

        return is_numeric($value) ? max(30, (int) $value) : $fallback;
    }

    /**
     * Wandelt eine skalare Kennung sicher in Text um.
     */
    private function keyString(mixed $value): string
    {
        return is_int($value) || is_string($value) ? (string) $value : '';
    }

    /**
     * Protokolliert eine Tokenausgabe ohne Tokenwerte oder Secrets.
     *
     * @param  list<string>  $scopes  Ausgegebene Scopes.
     */
    private function logTokenIssuance(
        OAuthClient $client,
        ?User $user,
        ?Organization $organization,
        array $scopes,
        string $grantType,
    ): void {
        unset($scopes);
        $actor = $user instanceof User
            ? $this->keyString($user->getKey())
            : ($organization instanceof Organization ? $organization->uuid : '');
        $this->audit->log(
            SecurityEventLogger::EVENT_OAUTH_TOKEN_ISSUED,
            SecurityEventLogger::OUTCOME_SUCCESS,
            [
                'actor_ref' => $actor !== ''
                    ? $this->audit->pseudonymousReference('actor', $actor)
                    : null,
                'client_ref' => $this->audit->pseudonymousReference('client', (string) $client->client_id),
                'mechanism' => SecurityEventLogger::MECHANISM_OAUTH,
                'reason' => $grantType,
            ],
        );
    }

    /**
     * Protokolliert einen abgelehnten Tokenvorgang ohne Geheimnisse.
     */
    private function logTokenFailure(OAuthClient $client, string $reason): void
    {
        $this->audit->log(
            SecurityEventLogger::EVENT_OAUTH_AUTHORIZATION_FAILED,
            SecurityEventLogger::OUTCOME_FAILURE,
            [
                'client_ref' => $this->audit->pseudonymousReference('client', (string) $client->client_id),
                'mechanism' => SecurityEventLogger::MECHANISM_OAUTH,
                'reason' => $reason,
            ],
        );
    }

    /**
     * Widerruft ein dem Benutzer gehörendes OAuth-Zugriffstoken samt seiner gesamten Token-Familie.
     */
    public function revokeUserToken(User $user, OAuthAccessToken $token): void
    {
        $tokenUserId = $token->user_id;
        if ($tokenUserId === null || $this->keyString($tokenUserId) !== $this->keyString($user->getKey())) {
            throw new \InvalidArgumentException('Token gehört nicht zu diesem Benutzer.');
        }
        $familyId = $token->family_id;
        if (is_string($familyId) && $familyId !== '') {
            $this->revokeFamily($familyId);
        } else {
            $now = now();
            $accessIds = [];
            foreach (OAuthAccessToken::query()
                ->where('user_id', $user->getKey())
                ->where('oauth_client_id', $token->oauth_client_id)
                ->pluck('id') as $accessId) {
                if (is_int($accessId) || is_string($accessId)) {
                    $accessIds[] = $accessId;
                }
            }
            OAuthAccessToken::query()
                ->where('user_id', $user->getKey())
                ->where('oauth_client_id', $token->oauth_client_id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => $now]);
            OAuthRefreshToken::query()
                ->where('user_id', $user->getKey())
                ->where('oauth_client_id', $token->oauth_client_id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => $now, 'used_at' => $now]);
            if ($accessIds !== []) {
                $this->downloads->revokeForOAuthAccessTokenIds($accessIds);
            }
        }
        $client = OAuthClient::query()->find($token->oauth_client_id);
        $this->audit->log(
            SecurityEventLogger::EVENT_OAUTH_TOKEN_REVOKED,
            SecurityEventLogger::OUTCOME_SUCCESS,
            [
                'actor_ref' => $this->audit->pseudonymousReference('actor', $this->keyString($user->getKey())),
                'client_ref' => $this->audit->pseudonymousReference(
                    'client',
                    $client instanceof OAuthClient ? $client->client_id : $this->keyString($token->oauth_client_id),
                ),
                'mechanism' => SecurityEventLogger::MECHANISM_OAUTH,
            ],
        );
    }
}
