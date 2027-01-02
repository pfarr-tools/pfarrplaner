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

namespace App\Services;

use App\GraphQL\Auth\GraphqlAuthContext;
use App\GraphQL\Auth\GraphqlRequestContext;
use App\GraphQL\Auth\GraphqlScope;
use App\GraphQL\Auth\GraphqlTokenAuthenticator;
use App\GraphQL\Support\DocumentAccessService;
use App\GraphQL\Support\DocumentDownloadException;
use App\GraphQL\Support\DocumentDownloadTarget;
use App\GraphQL\Support\DocumentDownloadUrl;
use App\GraphQL\Support\GraphqlAuditLogger;
use App\Models\DocumentArtifact;
use App\Models\GraphqlDocumentDownloadGrant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\URL;

/**
 * Erzeugt kurzlebige, kontextgebundene Downloadlinks und löst sie sicher ein.
 */
final class DocumentDownloadService
{
    /**
     * Erzeugt den Downloaddienst mit Zugriffskontrolle, Authentifizierung und Audit.
     */
    public function __construct(
        private readonly DocumentAccessService $access,
        private readonly GraphqlTokenAuthenticator $tokens,
        private readonly GraphqlAuditLogger $audit,
    ) {}

    /**
     * Erzeugt eine kurzlebige signierte Download-URL für genau ein Artefakt.
     */
    public function issue(
        GraphqlAuthContext $auth,
        DocumentArtifact $artifact,
        ?GraphqlRequestContext $requestContext = null,
    ): DocumentDownloadUrl {
        if (! $this->access->canView($auth, $artifact, $requestContext)) {
            throw new DocumentDownloadException(403, 'access_denied');
        }
        $ttl = config('graphql.downloads.ttl_seconds', 300);
        $seconds = is_numeric($ttl) ? max(30, min(900, (int) $ttl)) : 300;
        $rawToken = bin2hex(random_bytes(32));
        $signature = $this->signature($rawToken);
        $expiresAt = CarbonImmutable::now()->addSeconds($seconds);
        GraphqlDocumentDownloadGrant::query()->create([
            'token_hash' => hash('sha256', $rawToken),
            'document_artifact_id' => $artifact->getKey(),
            'auth_context_hash' => $auth->bindingHash(),
            'auth_token_type' => $auth->tokenType,
            'auth_token_id' => $auth->tokenId,
            'user_id' => $auth->user?->getKey(),
            'oauth_client_id' => $auth->client?->getKey(),
            'organization_id' => $auth->organization?->getKey(),
            'expires_at' => $expiresAt,
        ]);
        $url = route('graphql.download', ['token' => $rawToken.'.'.$signature]);
        if ($this->requireHttps()) {
            $url = $this->forceHttps($url);
        }
        $this->audit->downloadIssued($auth, $artifact);

        return new DocumentDownloadUrl($url, $expiresAt);
    }

    /**
     * Prüft Signatur, Ablauf, Kontext und aktuellen Berechtigungsstand eines Downloadlinks.
     *
     * @throws DocumentDownloadException Bei ungültigem, abgelaufenem, widerrufenem oder unberechtigtem Zugriff.
     */
    public function redeem(string $opaqueToken, ?string $bearerToken): DocumentDownloadTarget
    {
        $parts = explode('.', $opaqueToken);
        if (count($parts) !== 2 || preg_match('/^[a-f0-9]{64}$/', $parts[0]) !== 1
            || preg_match('/^[a-f0-9]{64}$/', $parts[1]) !== 1) {
            $this->audit->downloadRejected(null, null, 'invalid_token', 404);
            throw new DocumentDownloadException(404, 'invalid_token');
        }
        $rawToken = $parts[0];
        if (! hash_equals($this->signature($rawToken), $parts[1])) {
            $this->audit->downloadRejected(null, null, 'invalid_signature', 404);
            throw new DocumentDownloadException(404, 'invalid_signature');
        }
        $grant = GraphqlDocumentDownloadGrant::query()
            ->where('token_hash', hash('sha256', $rawToken))
            ->with(['artifact', 'client', 'organization'])
            ->first();
        if (! $grant instanceof GraphqlDocumentDownloadGrant) {
            $this->audit->downloadRejected(null, null, 'unknown_grant', 404);
            throw new DocumentDownloadException(404, 'unknown_grant');
        }
        $artifact = $grant->artifact;
        if (! $artifact instanceof DocumentArtifact) {
            $this->audit->downloadRejected(null, null, 'artifact_missing', 404, $grant);
            throw new DocumentDownloadException(404, 'artifact_missing');
        }
        if ($grant->revoked_at !== null) {
            $this->audit->downloadRejected(null, $artifact, 'grant_revoked', 410, $grant);
            throw new DocumentDownloadException(410, 'grant_revoked');
        }
        if ($grant->expires_at->isPast()) {
            $this->audit->downloadRejected(null, $artifact, 'grant_expired', 410, $grant);
            throw new DocumentDownloadException(410, 'grant_expired');
        }
        $auth = null;
        if (! $this->allowsBearerOnly($artifact)) {
            if ($bearerToken === null || trim($bearerToken) === '') {
                $this->audit->downloadRejected(null, $artifact, 'authentication_required', 401, $grant);
                throw new DocumentDownloadException(401, 'authentication_required');
            }
            $authenticated = $this->tokens->authenticate($bearerToken);
            if (! $authenticated instanceof GraphqlAuthContext) {
                $this->revokeGrant($grant);
                $this->audit->downloadRejected(null, $artifact, 'invalid_auth', 401, $grant);
                throw new DocumentDownloadException(401, 'invalid_auth');
            }
            if (! hash_equals($grant->auth_context_hash, $authenticated->bindingHash())) {
                $this->revokeGrant($grant);
                $this->audit->downloadRejected($authenticated, $artifact, 'context_mismatch', 403, $grant);
                throw new DocumentDownloadException(403, 'context_mismatch');
            }
            if (! $authenticated->hasScope(GraphqlScope::DOCUMENTS_READ)) {
                $this->revokeGrant($grant);
                $this->audit->downloadRejected($authenticated, $artifact, 'scope_missing', 403, $grant);
                throw new DocumentDownloadException(403, 'scope_missing');
            }
            if (! $this->access->canView($authenticated, $artifact)) {
                $this->revokeGrant($grant);
                $this->audit->downloadRejected($authenticated, $artifact, 'access_denied', 403, $grant);
                throw new DocumentDownloadException(403, 'access_denied');
            }
            $auth = $authenticated;
        }

        return new DocumentDownloadTarget($artifact, $grant, $auth);
    }

    /**
     * Markiert einen Download nach erfolgreicher Integritätsprüfung und Streamvorbereitung als eingelöst.
     */
    public function completeRedeem(DocumentDownloadTarget $target): void
    {
        if ($target->grant->redeemed_at === null) {
            $target->grant->forceFill(['redeemed_at' => now()])->save();
        }
        $this->audit->downloadRedeemed($target->auth, $target->artifact, $target->grant);
    }

    /**
     * Widerruft eine einzelne Downloadfreigabe.
     */
    public function revokeGrant(GraphqlDocumentDownloadGrant $grant): void
    {
        if ($grant->revoked_at === null) {
            $grant->forceFill(['revoked_at' => now()])->save();
        }
    }

    /**
     * Widerruft alle Downloadfreigaben eines persönlichen Tokens.
     */
    public function revokeForPersonalToken(int|string $tokenId): void
    {
        GraphqlDocumentDownloadGrant::query()
            ->where('auth_token_type', 'personal_access')
            ->where('auth_token_id', $tokenId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    /**
     * Widerruft alle Downloadfreigaben einer Menge von OAuth-Access-Tokens.
     *
     * @param  iterable<int|string>  $tokenIds  Access-Token-IDs.
     */
    public function revokeForOAuthAccessTokenIds(iterable $tokenIds): void
    {
        $ids = [];
        foreach ($tokenIds as $tokenId) {
            if (is_int($tokenId) || is_string($tokenId)) {
                $ids[] = $tokenId;
            }
        }
        if ($ids === []) {
            return;
        }
        GraphqlDocumentDownloadGrant::query()
            ->where('auth_token_type', 'oauth_access')
            ->whereIn('auth_token_id', $ids)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    /**
     * Widerruft alle Downloadfreigaben eines OAuth-Clients.
     */
    public function revokeForClient(int|string $clientId): void
    {
        GraphqlDocumentDownloadGrant::query()
            ->where('oauth_client_id', $clientId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    /**
     * Prüft, ob ein Artefakt ausdrücklich und global freigegeben rein per Bearer-Link ausgeliefert werden darf.
     */
    public function allowsBearerOnly(DocumentArtifact $artifact): bool
    {
        if (! $this->booleanConfig('graphql.downloads.bearer_only_allowed', false)) {
            return false;
        }
        $snapshot = $artifact->snapshot;

        return is_array($snapshot)
            && ($snapshot['allow_unauthenticated_download'] ?? false) === true;
    }

    /**
     * Widerruft alle Downloadfreigaben eines Benutzers.
     */
    public function revokeForUser(int|string $userId): void
    {
        GraphqlDocumentDownloadGrant::query()
            ->where('user_id', $userId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    /**
     * Prüft eine fail-closed konfigurierte HTTPS-Pflicht.
     */
    public function requireHttps(): bool
    {
        return $this->booleanConfig('graphql.downloads.require_https', true);
    }

    /**
     * Liest einen booleschen Konfigurationswert nur aus expliziten Wahr-/Falschwerten.
     *
     * Leere, nur aus Leerraum bestehende oder nicht gesetzte Werte fallen auf den
     * sicheren Standard zurück.
     */
    private function booleanConfig(string $key, bool $default): bool
    {
        $value = config($key, $default);
        if (is_bool($value)) {
            return $value;
        }
        if (! is_string($value)) {
            return $default;
        }

        return match (strtolower(trim($value))) {
            '1', 'true', 'on', 'yes' => true,
            '0', 'false', 'off', 'no' => false,
            default => $default,
        };
    }

    /**
     * Berechnet die HMAC-Signatur für einen Zufallstoken.
     */
    private function signature(string $rawToken): string
    {
        $key = config('app.key');

        return hash_hmac('sha256', $rawToken, is_string($key) ? $key : '');
    }

    /**
     * Erzwingt HTTPS für die ausgegebene Download-URL, sofern konfiguriert.
     */
    private function forceHttps(string $url): string
    {
        $secure = preg_replace('#^http://#i', 'https://', $url);

        return is_string($secure) ? $secure : $url;
    }
}
