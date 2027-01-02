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
use App\Services\OrganizationAccessService;
use App\Services\SecurityEventLogger;
use Illuminate\Support\Facades\DB;

/**
 * Stellt OAuth-2.0-Tokens aus, rotiert Refresh-Tokens und widerruft Zugänge.
 */
final class OAuthTokenService
{
    /**
     * Erzeugt den Dienst mit Client-, Organisations- und Auditprüfung.
     */
    public function __construct(
        private readonly OAuthClientService $clients,
        private readonly OrganizationAccessService $organizationAccess,
        private readonly SecurityEventLogger $audit,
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
    ): OAuthTokenResponse {
        $client = $this->authenticatedClient($clientId, $clientSecret);
        $this->requireGrant($client, OAuthClientService::GRANT_AUTHORIZATION_CODE);
        if ($code === null || $code === '' || $redirectUri === null || $redirectUri === '' || $codeVerifier === null) {
            throw new OAuthError(OAuthError::INVALID_REQUEST, 'Code, Redirect-URI und PKCE-Verifier sind erforderlich.');
        }
        if (preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $codeVerifier) !== 1) {
            throw new OAuthError(OAuthError::INVALID_GRANT, 'PKCE-Verifier ist ungültig.');
        }
        $stored = OAuthAuthorizationCode::query()
            ->where('code_hash', hash('sha256', $code))
            ->first();
        if (! $stored instanceof OAuthAuthorizationCode
            || $stored->oauth_client_id !== $client->getKey()
            || $stored->used_at !== null
            || $stored->revoked_at !== null
            || $stored->expires_at->isPast()) {
            $this->logTokenFailure($client, 'invalid_code');
            throw new OAuthError(OAuthError::INVALID_GRANT, 'Autorisierungscode ist ungültig oder abgelaufen.');
        }
        if (! hash_equals($stored->redirect_uri, $redirectUri)) {
            $this->logTokenFailure($client, 'redirect_uri_mismatch');
            throw new OAuthError(OAuthError::INVALID_GRANT, 'Redirect-URI stimmt nicht überein.');
        }
        $expectedChallenge = rtrim(
            strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'),
            '=',
        );
        if ($stored->code_challenge_method !== 'S256'
            || ! hash_equals($stored->code_challenge, $expectedChallenge)) {
            $this->logTokenFailure($client, 'pkce_verification_failed');
            throw new OAuthError(OAuthError::INVALID_GRANT, 'PKCE-Prüfung fehlgeschlagen.');
        }
        $user = $stored->user;
        if (! $user instanceof User || ! $user->isOfficialUser || $user->isLocked) {
            $this->logTokenFailure($client, 'account_unavailable');
            throw new OAuthError(OAuthError::INVALID_GRANT, 'Benutzerkonto ist nicht aktiv.');
        }
        $scopes = $this->validScopes($stored->scopes, $client->allowedScopes());
        if ($scopes === []) {
            throw new OAuthError(OAuthError::INVALID_SCOPE, 'Keine gültigen Scopes vorhanden.');
        }
        $response = DB::transaction(function () use ($stored, $client, $user, $scopes): OAuthTokenResponse {
            $stored->forceFill(['used_at' => now()])->save();

            return $this->issueTokens($client, $user, null, $scopes, true);
        });
        $this->logTokenIssuance($client, $user, null, $scopes, OAuthClientService::GRANT_AUTHORIZATION_CODE);

        return $response;
    }

    /**
     * Stellt ein kurzlebiges Access-Token für ein organisationsgebundenes Dienstkonto aus.
     */
    public function issueClientCredentials(
        ?string $clientId,
        ?string $clientSecret,
        ?string $scope,
    ): OAuthTokenResponse {
        $client = $this->authenticatedClient($clientId, $clientSecret);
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
    ): OAuthTokenResponse {
        $client = $this->authenticatedClient($clientId, $clientSecret);
        $this->requireGrant($client, OAuthClientService::GRANT_REFRESH_TOKEN);
        if ($refreshToken === null || $refreshToken === '') {
            throw new OAuthError(OAuthError::INVALID_REQUEST, 'Refresh-Token ist erforderlich.');
        }
        $stored = OAuthRefreshToken::query()
            ->where('token_hash', hash('sha256', $refreshToken))
            ->with('user')
            ->first();
        if (! $stored instanceof OAuthRefreshToken || $stored->oauth_client_id !== $client->getKey()) {
            $this->logTokenFailure($client, 'refresh_token_invalid');
            throw new OAuthError(OAuthError::INVALID_GRANT, 'Refresh-Token ist ungültig.');
        }
        if ($stored->used_at !== null) {
            $this->revokeRefreshFamily($stored->family_id);
            $this->logTokenFailure($client, 'refresh_token_reuse');
            throw new OAuthError(OAuthError::INVALID_GRANT, 'Refresh-Token wurde bereits verwendet.');
        }
        if ($stored->revoked_at !== null || $stored->expires_at->isPast()) {
            $this->logTokenFailure($client, 'refresh_token_expired');
            throw new OAuthError(OAuthError::INVALID_GRANT, 'Refresh-Token ist abgelaufen oder widerrufen.');
        }
        $user = $stored->user;
        if (! $user instanceof User || ! $user->isOfficialUser || $user->isLocked) {
            $this->logTokenFailure($client, 'account_unavailable');
            throw new OAuthError(OAuthError::INVALID_GRANT, 'Benutzerkonto ist nicht aktiv.');
        }
        $originalScopes = $this->validScopes($stored->scopes, $client->allowedScopes());
        $scopes = $this->requestedScopes($scope, $originalScopes, $originalScopes);
        if ($scopes === []) {
            throw new OAuthError(OAuthError::INVALID_SCOPE, 'Angeforderter Scope ist nicht zulässig.');
        }
        $response = DB::transaction(function () use ($stored, $client, $user, $scopes): OAuthTokenResponse {
            $stored->forceFill([
                'used_at' => now(),
                'revoked_at' => now(),
            ])->save();

            return $this->issueTokens($client, $user, null, $scopes, true, $stored->family_id);
        });
        $this->logTokenIssuance($client, $user, null, $scopes, OAuthClientService::GRANT_REFRESH_TOKEN);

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
    ): void {
        $client = $this->authenticatedClient($clientId, $clientSecret);
        if ($token === null || $token === '') {
            return;
        }
        $hash = hash('sha256', $token);
        $revoked = false;
        if ($tokenTypeHint !== 'refresh_token') {
            $access = OAuthAccessToken::query()
                ->where('token_hash', $hash)
                ->where('oauth_client_id', $client->getKey())
                ->first();
            if ($access instanceof OAuthAccessToken && $access->revoked_at === null) {
                $access->forceFill(['revoked_at' => now()])->save();
                $revoked = true;
            }
        }
        if ($tokenTypeHint !== 'access_token') {
            $refresh = OAuthRefreshToken::query()
                ->where('token_hash', $hash)
                ->where('oauth_client_id', $client->getKey())
                ->first();
            if ($refresh instanceof OAuthRefreshToken) {
                $this->revokeRefreshFamily($refresh->family_id);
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
    ): array {
        $client = $this->authenticatedClient($clientId, $clientSecret);
        $inactive = ['active' => false];
        if ($token === null || $token === '') {
            return $inactive;
        }
        $hash = hash('sha256', $token);
        $access = OAuthAccessToken::query()
            ->where('token_hash', $hash)
            ->where('oauth_client_id', $client->getKey())
            ->with(['user', 'organization'])
            ->first();
        if ($access instanceof OAuthAccessToken && $access->isUsable()) {
            $subject = $access->user instanceof User
                ? $this->keyString($access->user->getKey())
                : ($access->organization instanceof Organization ? $access->organization->uuid : '');

            return [
                'active' => true,
                'client_id' => $client->client_id,
                'sub' => $subject,
                'scope' => implode(' ', array_values(array_filter($access->scopes, 'is_string'))),
                'token_type' => 'Bearer',
                'exp' => $access->expires_at->timestamp,
            ];
        }
        $refresh = OAuthRefreshToken::query()
            ->where('token_hash', $hash)
            ->where('oauth_client_id', $client->getKey())
            ->first();
        if ($refresh instanceof OAuthRefreshToken
            && $refresh->used_at === null
            && $refresh->revoked_at === null
            && $refresh->expires_at->isFuture()) {
            return [
                'active' => true,
                'client_id' => $client->client_id,
                'sub' => (string) $refresh->user_id,
                'scope' => implode(' ', array_values(array_filter($refresh->scopes, 'is_string'))),
                'token_type' => 'refresh_token',
                'exp' => $refresh->expires_at->timestamp,
            ];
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
        $accessTtl = $this->ttlSeconds('oauth.access_token_ttl_seconds', 900);
        $rawAccess = 'pp_at_'.bin2hex(random_bytes(32));
        OAuthAccessToken::query()->create([
            'token_hash' => hash('sha256', $rawAccess),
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
                'family_id' => $familyId ?? bin2hex(random_bytes(16)),
                'oauth_client_id' => $client->getKey(),
                'user_id' => $user->getKey(),
                'scopes' => $scopes,
                'expires_at' => now()->addSeconds($refreshTtl),
            ]);
        }

        return new OAuthTokenResponse($rawAccess, $accessTtl, $rawRefresh, $scopes);
    }

    /**
     * Widerruft alle Refresh-Tokens einer Token-Familie.
     */
    private function revokeRefreshFamily(string $familyId): void
    {
        $now = now();
        OAuthRefreshToken::query()
            ->where('family_id', $familyId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => $now, 'used_at' => $now]);
    }

    /**
     * Authentifiziert einen Client für einen Token-Endpunktaufruf.
     */
    private function authenticatedClient(?string $clientId, ?string $clientSecret): OAuthClient
    {
        if ($clientId === null || $clientId === '') {
            throw new OAuthError(OAuthError::INVALID_REQUEST, 'client_id ist erforderlich.');
        }

        return $this->clients->authenticateClient($clientId, $clientSecret);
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
     * Widerruft ein dem Benutzer gehörendes OAuth-Zugriffstoken samt Refresh-Tokens des Clients.
     */
    public function revokeUserToken(User $user, OAuthAccessToken $token): void
    {
        $tokenUserId = $token->user_id;
        if ($tokenUserId === null || $this->keyString($tokenUserId) !== $this->keyString($user->getKey())) {
            throw new \InvalidArgumentException('Token gehört nicht zu diesem Benutzer.');
        }
        $now = now();
        $token->forceFill(['revoked_at' => $now])->save();
        OAuthRefreshToken::query()
            ->where('user_id', $user->getKey())
            ->where('oauth_client_id', $token->oauth_client_id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => $now, 'used_at' => $now]);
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
