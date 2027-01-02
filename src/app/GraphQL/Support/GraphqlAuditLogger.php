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

namespace App\GraphQL\Support;

use App\GraphQL\Auth\GraphqlAuthContext;
use App\Models\DocumentArtifact;
use App\Models\GraphqlDocumentDownloadGrant;
use App\Models\OAuthClient;
use App\Models\Organization;
use App\Services\SecurityEventLogger;

/**
 * Schreibt pseudonyme Auditereignisse für GraphQL, OAuth und Dateidownloads.
 *
 * Es werden weder Query-Inhalte noch Tokens, Secrets oder Download-URLs
 * protokolliert.
 */
final class GraphqlAuditLogger
{
    /**
     * Erzeugt den Auditlogger mit zentralem Sicherheitslogger.
     */
    public function __construct(private readonly SecurityEventLogger $logger) {}

    /**
     * Protokolliert eine GraphQL-Abfrage mit Akteur- und Clientbezug.
     */
    public function query(
        GraphqlAuthContext $auth,
        string $outcome,
        ?string $reason = null,
        ?int $status = null,
        ?string $route = 'graphql.v1',
    ): void {
        $this->logger->log(
            $outcome === SecurityEventLogger::OUTCOME_SUCCESS && $reason === null
                ? SecurityEventLogger::EVENT_GRAPHQL_QUERY_EXECUTED
                : SecurityEventLogger::EVENT_GRAPHQL_QUERY_REJECTED,
            $outcome,
            [
                'actor_ref' => $this->actorReference($auth),
                'client_ref' => $this->clientReference($auth),
                'mechanism' => $this->mechanism($auth),
                'reason' => $reason,
                'route' => $route,
                'status' => $status,
            ],
        );
    }

    /**
     * Protokolliert eine fehlgeschlagene Authentifizierung ohne Tokenwert.
     */
    public function authenticationFailed(): void
    {
        $this->logger->log(
            SecurityEventLogger::EVENT_GRAPHQL_AUTH_FAILED,
            SecurityEventLogger::OUTCOME_FAILURE,
            [
                'mechanism' => SecurityEventLogger::MECHANISM_OAUTH,
                'reason' => SecurityEventLogger::REASON_INVALID_CREDENTIALS,
                'route' => 'graphql.v1',
            ],
        );
    }

    /**
     * Protokolliert eine fehlgeschlagene OAuth-Client-Authentifizierung ohne Secrets.
     */
    public function oauthClientAuthenticationFailed(
        ?string $clientId,
        string $reason,
        string $route,
        int $status = 401,
    ): void {
        $this->logger->log(
            SecurityEventLogger::EVENT_OAUTH_AUTHORIZATION_FAILED,
            SecurityEventLogger::OUTCOME_FAILURE,
            [
                'client_ref' => is_string($clientId) && $clientId !== ''
                    ? $this->logger->pseudonymousReference('client', $clientId)
                    : null,
                'mechanism' => SecurityEventLogger::MECHANISM_OAUTH,
                'reason' => $reason,
                'route' => $route,
                'status' => $status,
            ],
        );
    }

    /**
     * Protokolliert die Ausgabe eines kurzlebigen Downloadlinks.
     */
    public function downloadIssued(GraphqlAuthContext $auth, DocumentArtifact $artifact): void
    {
        $this->logger->log(
            SecurityEventLogger::EVENT_GRAPHQL_DOWNLOAD_ISSUED,
            SecurityEventLogger::OUTCOME_SUCCESS,
            [
                'actor_ref' => $this->actorReference($auth),
                'client_ref' => $this->clientReference($auth),
                'target_ref' => $this->logger->pseudonymousReference('artifact', $artifact->uuid),
                'mechanism' => $this->mechanism($auth),
                'route' => 'graphql.download',
            ],
        );
    }

    /**
     * Protokolliert eine erfolgreiche Dateiauslieferung.
     */
    public function downloadRedeemed(
        ?GraphqlAuthContext $auth,
        DocumentArtifact $artifact,
        ?GraphqlDocumentDownloadGrant $grant = null,
    ): void {
        $this->logger->log(
            SecurityEventLogger::EVENT_GRAPHQL_DOWNLOAD_REDEEMED,
            SecurityEventLogger::OUTCOME_SUCCESS,
            [
                'actor_ref' => $this->downloadActorReference($auth, $grant),
                'client_ref' => $this->downloadClientReference($auth, $grant),
                'target_ref' => $this->logger->pseudonymousReference('artifact', $artifact->uuid),
                'mechanism' => $auth instanceof GraphqlAuthContext
                    ? $this->mechanism($auth)
                    : SecurityEventLogger::MECHANISM_SIGNED_LINK,
                'route' => 'graphql.download',
            ],
        );
    }

    /**
     * Protokolliert einen abgelehnten Downloadversuch ohne URL oder Token.
     */
    public function downloadRejected(
        ?GraphqlAuthContext $auth,
        ?DocumentArtifact $artifact,
        string $reason,
        int $status,
        ?GraphqlDocumentDownloadGrant $grant = null,
    ): void {
        $this->logger->log(
            SecurityEventLogger::EVENT_GRAPHQL_DOWNLOAD_REJECTED,
            SecurityEventLogger::OUTCOME_BLOCKED,
            [
                'actor_ref' => $this->downloadActorReference($auth, $grant),
                'client_ref' => $this->downloadClientReference($auth, $grant),
                'target_ref' => $artifact instanceof DocumentArtifact
                    ? $this->logger->pseudonymousReference('artifact', $artifact->uuid)
                    : null,
                'mechanism' => SecurityEventLogger::MECHANISM_SIGNED_LINK,
                'reason' => $reason,
                'route' => 'graphql.download',
                'status' => $status,
            ],
        );
    }

    /**
     * Ermittelt den pseudonymen Akteur aus Authentifizierung oder gespeicherter Grant-Zuordnung.
     */
    private function downloadActorReference(
        ?GraphqlAuthContext $auth,
        ?GraphqlDocumentDownloadGrant $grant,
    ): ?string {
        if ($auth instanceof GraphqlAuthContext) {
            return $this->actorReference($auth);
        }
        if (! $grant instanceof GraphqlDocumentDownloadGrant) {
            return null;
        }
        if ($grant->user_id !== null) {
            return $this->logger->pseudonymousReference('actor', (string) $grant->user_id);
        }
        if ($grant->organization_id !== null) {
            $organization = $grant->relationLoaded('organization')
                ? $grant->getRelation('organization')
                : Organization::query()->find($grant->organization_id);
            if ($organization instanceof Organization) {
                return $this->logger->pseudonymousReference('actor', 'organization:'.$organization->uuid);
            }
        }

        return null;
    }

    /**
     * Ermittelt den pseudonymen Client aus Authentifizierung oder gespeicherter Grant-Zuordnung.
     */
    private function downloadClientReference(
        ?GraphqlAuthContext $auth,
        ?GraphqlDocumentDownloadGrant $grant,
    ): ?string {
        if ($auth instanceof GraphqlAuthContext) {
            return $this->clientReference($auth);
        }
        if (! $grant instanceof GraphqlDocumentDownloadGrant) {
            return null;
        }
        if ($grant->oauth_client_id !== null) {
            $client = $grant->relationLoaded('client')
                ? $grant->getRelation('client')
                : OAuthClient::query()->find($grant->oauth_client_id);
            if ($client instanceof OAuthClient) {
                return $this->logger->pseudonymousReference('client', $client->client_id);
            }
        }
        if ($grant->auth_token_type === 'personal_access' && $grant->auth_token_id !== null) {
            return $this->logger->pseudonymousReference('personal_token', (string) $grant->auth_token_id);
        }

        return null;
    }

    /**
     * Ermittelt den pseudonymen Akteurverweis.
     */
    private function actorReference(GraphqlAuthContext $auth): ?string
    {
        if ($auth->user !== null) {
            $id = $auth->user->getKey();
            if (is_int($id) || is_string($id)) {
                return $this->logger->pseudonymousReference('actor', (string) $id);
            }
        }
        if ($auth->organization !== null) {
            return $this->logger->pseudonymousReference('actor', 'organization:'.$auth->organization->uuid);
        }

        return null;
    }

    /**
     * Ermittelt den pseudonymen Clientverweis.
     */
    private function clientReference(GraphqlAuthContext $auth): ?string
    {
        if ($auth->client !== null) {
            return $this->logger->pseudonymousReference('client', $auth->client->client_id);
        }
        if ($auth->tokenId !== null) {
            return $this->logger->pseudonymousReference('personal_token', (string) $auth->tokenId);
        }

        return null;
    }

    /**
     * Ordnet den Token-Typ einem Mechanismus des Sicherheitskatalogs zu.
     */
    private function mechanism(GraphqlAuthContext $auth): string
    {
        return $auth->tokenType === 'personal_access'
            ? SecurityEventLogger::MECHANISM_PERSONAL_TOKEN
            : SecurityEventLogger::MECHANISM_OAUTH;
    }
}
