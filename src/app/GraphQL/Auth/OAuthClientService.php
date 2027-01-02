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

/**
 * Registriert, rotiert und widerruft OAuth-Clients mit sicherer Secret-Speicherung.
 */
final class OAuthClientService
{
    public const AUTH_METHOD_NONE = 'none';

    public const AUTH_METHOD_BASIC = 'client_secret_basic';

    public const AUTH_METHOD_POST = 'client_secret_post';

    public const GRANT_AUTHORIZATION_CODE = 'authorization_code';

    public const GRANT_REFRESH_TOKEN = 'refresh_token';

    public const GRANT_CLIENT_CREDENTIALS = 'client_credentials';

    /**
     * Erzeugt den Dienst mit Organisationsberechtigungsprüfung.
     */
    public function __construct(
        private readonly OrganizationAccessService $organizationAccess,
        private readonly DocumentDownloadService $downloads,
    ) {}

    /**
     * Registriert einen benutzerverwalteten Client für Authorization Code mit PKCE.
     *
     * @param  list<string>  $redirectUris  Exakt erlaubte Redirect-URIs.
     * @param  list<string>  $scopes  Zulässige Lesescopes.
     */
    public function registerUserClient(
        User $owner,
        string $name,
        array $redirectUris,
        array $scopes,
        string $authMethod = self::AUTH_METHOD_NONE,
    ): OAuthClientRegistration {
        $validatedScopes = $this->normalizeScopes($scopes);
        $validatedUris = $this->normalizeRedirectUris($redirectUris);
        if (! in_array($authMethod, [
            self::AUTH_METHOD_NONE,
            self::AUTH_METHOD_BASIC,
            self::AUTH_METHOD_POST,
        ], true)) {
            throw new \InvalidArgumentException('Nicht unterstützte Authentifizierungsmethode.');
        }
        $secret = $authMethod === self::AUTH_METHOD_NONE ? null : $this->newSecret();
        $client = OAuthClient::query()->create([
            'client_id' => $this->newClientId(),
            'name' => $this->normalizeName($name),
            'secret_hash' => $secret !== null ? hash('sha256', $secret) : null,
            'token_endpoint_auth_method' => $authMethod,
            'grant_types' => [self::GRANT_AUTHORIZATION_CODE, self::GRANT_REFRESH_TOKEN],
            'redirect_uris' => $validatedUris,
            'scopes' => $validatedScopes,
            'organization_id' => null,
            'created_by_user_id' => $owner->getKey(),
            'active' => true,
        ]);

        return new OAuthClientRegistration($client, $secret);
    }

    /**
     * Registriert einen organisationsgebundenen Client für Client Credentials.
     *
     * @param  list<string>  $scopes  Zulässige Lesescopes.
     */
    public function registerOrganizationClient(
        User $actor,
        Organization $organization,
        string $name,
        array $scopes,
        string $authMethod = self::AUTH_METHOD_BASIC,
    ): OAuthClientRegistration {
        if (! $this->organizationAccess->canAdminister($actor, $organization)) {
            throw new \InvalidArgumentException('Keine Berechtigung für diese Organisation.');
        }
        if (! $this->organizationAccess->isActive($organization)) {
            throw new \InvalidArgumentException('Organisation ist nicht aktiv.');
        }
        if (! in_array($authMethod, [self::AUTH_METHOD_BASIC, self::AUTH_METHOD_POST], true)) {
            throw new \InvalidArgumentException('Organisationsclients benötigen ein Client-Secret.');
        }
        $validatedScopes = $this->normalizeScopes($scopes);
        $secret = $this->newSecret();
        $client = OAuthClient::query()->create([
            'client_id' => $this->newClientId(),
            'name' => $this->normalizeName($name),
            'secret_hash' => hash('sha256', $secret),
            'token_endpoint_auth_method' => $authMethod,
            'grant_types' => [self::GRANT_CLIENT_CREDENTIALS],
            'redirect_uris' => [],
            'scopes' => $validatedScopes,
            'organization_id' => $organization->getKey(),
            'created_by_user_id' => $actor->getKey(),
            'active' => true,
        ]);

        return new OAuthClientRegistration($client, $secret);
    }

    /**
     * Prüft, ob eine Person einen Client verwalten darf.
     */
    public function canManage(User $actor, OAuthClient $client): bool
    {
        if ($client->organization_id !== null) {
            $organization = $client->organization;
            if (! $organization instanceof Organization) {
                return false;
            }

            return $this->organizationAccess->canAdminister($actor, $organization);
        }
        $ownerId = $client->created_by_user_id;
        $actorId = $actor->getKey();

        return is_numeric($ownerId) && is_numeric($actorId) && (int) $ownerId === (int) $actorId;
    }

    /**
     * Rotiert das Client-Secret und widerruft alle bisherigen Tokens des Clients.
     */
    public function rotateSecret(User $actor, OAuthClient $client): OAuthClientRegistration
    {
        if (! $this->canManage($actor, $client)) {
            throw new \InvalidArgumentException('Keine Berechtigung für diesen Client.');
        }
        if ($client->isPublic()) {
            throw new \InvalidArgumentException('Öffentliche Clients besitzen kein Secret.');
        }
        $secret = $this->newSecret();
        $client->forceFill([
            'secret_hash' => hash('sha256', $secret),
            'secret_rotated_at' => now(),
        ])->save();
        $this->revokeTokens($client);

        return new OAuthClientRegistration($client->refresh(), $secret);
    }

    /**
     * Widerruft einen Client und alle zugehörigen Tokens und Codes.
     */
    public function deactivate(User $actor, OAuthClient $client): void
    {
        if (! $this->canManage($actor, $client)) {
            throw new \InvalidArgumentException('Keine Berechtigung für diesen Client.');
        }
        $client->forceFill([
            'active' => false,
            'revoked_at' => now(),
        ])->save();
        $this->revokeTokens($client);
    }

    /**
     * Validiert Client-ID, Auth-Methode und optionales Secret für Token-Endpunkte.
     *
     * Ohne explizit übermittelte Methode wird die registrierte Methode verwendet,
     * damit interne Aufrufer kompatibel bleiben; die HTTP-Endpunkte übergeben
     * die tatsächlich verwendete Methode immer explizit.
     */
    public function authenticateClient(string $clientId, ?string $clientSecret, ?string $authMethod = null): OAuthClient
    {
        $client = OAuthClient::query()->where('client_id', $clientId)->first();
        if (! $client instanceof OAuthClient || ! $client->isUsable()) {
            throw new OAuthError(OAuthError::INVALID_CLIENT, 'Client ist ungültig.', 401);
        }
        $registeredMethod = $client->token_endpoint_auth_method;
        $effectiveMethod = $authMethod ?? $registeredMethod;
        if ($effectiveMethod !== $registeredMethod) {
            throw new OAuthError(OAuthError::INVALID_CLIENT, 'Client ist ungültig.', 401);
        }
        if ($registeredMethod === self::AUTH_METHOD_NONE) {
            if (is_string($clientSecret) && $clientSecret !== '') {
                throw new OAuthError(OAuthError::INVALID_CLIENT, 'Client ist ungültig.', 401);
            }

            return $client;
        }
        if ($registeredMethod !== self::AUTH_METHOD_BASIC && $registeredMethod !== self::AUTH_METHOD_POST) {
            throw new OAuthError(OAuthError::INVALID_CLIENT, 'Client ist ungültig.', 401);
        }
        if (! is_string($clientSecret) || $clientSecret === '' || ! is_string($client->secret_hash)) {
            throw new OAuthError(OAuthError::INVALID_CLIENT, 'Client ist ungültig.', 401);
        }
        if (! hash_equals($client->secret_hash, hash('sha256', $clientSecret))) {
            throw new OAuthError(OAuthError::INVALID_CLIENT, 'Client ist ungültig.', 401);
        }

        return $client;
    }

    /**
     * Prüft eine Liste von Redirect-URIs und normalisiert sie.
     *
     * @param  list<string>  $redirectUris  Rohwerte aus Formular oder Registrierung.
     * @return list<string>
     */
    public function normalizeRedirectUris(array $redirectUris): array
    {
        $normalized = [];
        foreach ($redirectUris as $uri) {
            if (! is_string($uri)) {
                throw new \InvalidArgumentException('Redirect-URI ist ungültig.');
            }
            $trimmed = trim($uri);
            if (! $this->isValidRedirectUri($trimmed)) {
                throw new \InvalidArgumentException('Redirect-URI ist ungültig.');
            }
            $normalized[$trimmed] = true;
        }
        if ($normalized === [] || count($normalized) > 10) {
            throw new \InvalidArgumentException('Redirect-URI ist ungültig.');
        }

        return array_keys($normalized);
    }

    /**
     * Prüft eine Redirect-URI auf HTTPS, exakte Form und fehlende Wildcards.
     */
    public function isValidRedirectUri(string $uri): bool
    {
        if ($uri === '' || strlen($uri) > 2048 || preg_match('/[\s\x00-\x1F\x7F*\\\\#]/', $uri) === 1) {
            return false;
        }
        $parts = parse_url($uri);
        if (! is_array($parts)) {
            return false;
        }
        $scheme = $parts['scheme'] ?? null;
        $host = $parts['host'] ?? null;
        if (! is_string($scheme) || ! is_string($host) || $host === '') {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if ($scheme === 'https') {
            return true;
        }
        if ($scheme === 'http') {
            return in_array(strtolower($host), ['localhost', '127.0.0.1', '[::1]', '::1'], true);
        }

        return false;
    }

    /**
     * Normalisiert und prüft ausschließlich bekannte Lesescopes.
     *
     * @param  list<string>  $scopes  Scope-Werte.
     * @return list<string>
     */
    public function normalizeScopes(array $scopes): array
    {
        $normalized = [];
        foreach ($scopes as $scope) {
            if (! is_string($scope) || GraphqlScope::tryFrom(trim($scope)) === null) {
                throw new \InvalidArgumentException('Unzulässiger Scope.');
            }
            $normalized[trim($scope)] = true;
        }
        if ($normalized === []) {
            throw new \InvalidArgumentException('Mindestens ein Lesescope ist erforderlich.');
        }

        return array_keys($normalized);
    }

    /**
     * Erzeugt eine öffentliche Client-ID mit ausreichender Zufälligkeit.
     */
    private function newClientId(): string
    {
        return 'ppc_'.bin2hex(random_bytes(16));
    }

    /**
     * Erzeugt ein hochwertiges Client-Secret.
     */
    private function newSecret(): string
    {
        return 'pps_'.bin2hex(random_bytes(32));
    }

    /**
     * Normalisiert den Clientnamen.
     */
    private function normalizeName(string $name): string
    {
        $trimmed = trim($name);
        if ($trimmed === '' || mb_strlen($trimmed) > 191) {
            throw new \InvalidArgumentException('Clientname ist ungültig.');
        }

        return $trimmed;
    }

    /**
     * Widerruft alle Tokens und Autorisierungscodes eines Clients.
     */
    public function revokeTokens(OAuthClient $client): void
    {
        $now = now();
        OAuthAccessToken::query()
            ->where('oauth_client_id', $client->getKey())
            ->whereNull('revoked_at')
            ->update(['revoked_at' => $now]);
        OAuthRefreshToken::query()
            ->where('oauth_client_id', $client->getKey())
            ->whereNull('revoked_at')
            ->update(['revoked_at' => $now, 'used_at' => $now]);
        OAuthAuthorizationCode::query()
            ->where('oauth_client_id', $client->getKey())
            ->whereNull('revoked_at')
            ->update(['revoked_at' => $now]);
        $clientId = $client->getKey();
        if (is_int($clientId) || is_string($clientId)) {
            $this->downloads->revokeForClient($clientId);
        }
    }
}
