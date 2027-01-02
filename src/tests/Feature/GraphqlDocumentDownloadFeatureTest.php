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

namespace Tests\Feature;

use App\GraphQL\Auth\GraphqlScope;
use App\GraphQL\Auth\OAuthClientService;
use App\GraphQL\Support\GraphqlIdCodec;
use App\Models\DocumentArtifact;
use App\Models\GraphqlDocumentDownloadGrant;
use App\Models\Organization;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\DocumentDownloadService;
use App\Services\UserAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\GraphqlApiTestHelpers;
use Tests\TestCase;

/**
 * Prüft GraphQL-Dokumentmetadaten, signierte Downloadlinks, Streaming, Widerruf und Audit.
 */
final class GraphqlDocumentDownloadFeatureTest extends TestCase
{
    use GraphqlApiTestHelpers;
    use RefreshDatabase;

    public function test_metadata_query_does_not_create_a_download_grant_and_download_field_issues_hashed_https_link(): void
    {
        [$user, $city, $service, $artifact, $token] = $this->documentScenario();
        $documentId = GraphqlIdCodec::encode('document', $artifact->uuid);

        $metadata = $this->graphqlRequest($token, '
            query($id: ID!) {
              document(id: $id) { id filename kind mimeType size checksum createdAt }
            }
        ', ['id' => $documentId])->assertOk();
        $metadata->assertJsonPath('data.document.kind', 'report');
        $metadata->assertJsonPath('data.document.mimeType', 'text/plain');
        $metadata->assertJsonPath('data.document.size', (string) strlen('Vertraulicher Inhalt'));
        $metadata->assertJsonPath('data.document.checksum', hash('sha256', 'Vertraulicher Inhalt'));
        self::assertIsString($metadata->json('data.document.filename'));
        self::assertStringNotContainsString('document-artifacts/', (string) $metadata->getContent());
        self::assertStringNotContainsString($artifact->path, (string) $metadata->getContent());
        self::assertSame(0, GraphqlDocumentDownloadGrant::query()->count());

        $response = $this->graphqlRequest($token, '
            query($id: ID!) {
              document(id: $id) {
                download { url expiresAt }
              }
            }
        ', ['id' => $documentId])->assertOk();
        $url = $response->json('data.document.download.url');
        $expiresAt = $response->json('data.document.download.expiresAt');
        self::assertIsString($url);
        self::assertIsString($expiresAt);
        self::assertStringStartsWith('https://', $url);
        self::assertStringContainsString('/api/graphql/v1/downloads/', $url);
        self::assertStringNotContainsString('document-artifacts', $url);

        $path = (string) parse_url($url, PHP_URL_PATH);
        $opaqueToken = basename($path);
        $parts = explode('.', $opaqueToken);
        self::assertCount(2, $parts);
        $rawToken = $parts[0];
        $grant = GraphqlDocumentDownloadGrant::query()->first();
        self::assertNotNull($grant);
        self::assertSame(hash('sha256', $rawToken), $grant->token_hash);
        self::assertNotSame($rawToken, $grant->token_hash);
        self::assertSame($artifact->id, $grant->document_artifact_id);
        self::assertSame($user->id, $grant->user_id);
        $seconds = $grant->expires_at->getTimestamp() - $grant->created_at->getTimestamp();
        self::assertGreaterThanOrEqual(290, $seconds);
        self::assertLessThanOrEqual(310, $seconds);
        self::assertGreaterThan(0, $grant->id);
        self::assertSame($this->keyString($service->getKey()), $artifact->owner_id);
    }

    public function test_signed_link_streams_private_file_with_safe_headers_and_audit(): void
    {
        [$user, , , $artifact, $token] = $this->documentScenario();
        $logs = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$logs): void {
            $logs[] = serialize([$event->level, $event->message, $event->context]);
        });
        $url = $this->issueDownloadUrl($token, $artifact);

        $this->flushHeaders();
        $response = $this->withToken($token)->get($url)->assertOk();
        self::assertSame('Vertraulicher Inhalt', $response->streamedContent());
        self::assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        self::assertStringContainsString('attachment; filename=', (string) $response->headers->get('Content-Disposition'));
        self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        self::assertStringContainsString("default-src 'none'", (string) $response->headers->get('Content-Security-Policy'));

        $grant = GraphqlDocumentDownloadGrant::query()->first();
        self::assertNotNull($grant);
        self::assertNotNull($grant->redeemed_at);

        $serializedLogs = implode("\n", $logs);
        self::assertStringContainsString('api.graphql.download.issued', $serializedLogs);
        self::assertStringContainsString('api.graphql.download.redeemed', $serializedLogs);
        self::assertStringNotContainsString($token, $serializedLogs);
        self::assertStringNotContainsString($url, $serializedLogs);
        self::assertStringNotContainsString('Vertraulicher Inhalt', $serializedLogs);
        self::assertStringNotContainsString($artifact->path, $serializedLogs);
        self::assertNotSame('', (string) $user->id);
    }

    public function test_confidential_download_requires_current_authentication_and_authorization(): void
    {
        [$user, $city, , $artifact, $token] = $this->documentScenario();
        $url = $this->issueDownloadUrl($token, $artifact);

        $this->flushHeaders();
        $this->get($url)->assertStatus(401)->assertHeader('X-Download-Rejection', 'authentication_required');

        $other = $this->graphqlUser([$city->id]);
        $otherToken = $this->graphqlPersonalToken($other, [GraphqlScope::DOCUMENTS_READ]);
        $this->flushHeaders();
        $this->withToken($otherToken)->get($url)
            ->assertStatus(403)
            ->assertHeader('X-Download-Rejection', 'context_mismatch');

        // Ein Kontextbruch widerruft die konkrete Freigabe dauerhaft.
        $afterMismatchGrant = GraphqlDocumentDownloadGrant::query()->latest('id')->firstOrFail();
        self::assertNotNull($afterMismatchGrant->revoked_at);
        $this->flushHeaders();
        $this->withToken($otherToken)->get($url)
            ->assertStatus(410)
            ->assertHeader('X-Download-Rejection', 'grant_revoked');

        // Rechteentzug zwischen Ausgabe und Einlösung wirkt sofort.
        $revocationUrl = $this->issueDownloadUrl($token, $artifact);
        $user->cities()->detach($city->id);
        $this->flushHeaders();
        $this->withToken($token)->get($revocationUrl)
            ->assertStatus(403)
            ->assertHeader('X-Download-Rejection', 'access_denied');

        // Neuer Link nach wiederhergestelltem Recht, dann Token-Widerruf.
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $secondUrl = $this->issueDownloadUrl($token, $artifact);
        $user->tokens()->delete();
        $this->flushHeaders();
        $this->withToken($token)->get($secondUrl)
            ->assertStatus(401)
            ->assertHeader('X-Download-Rejection', 'invalid_auth');
    }

    public function test_manipulated_expired_revoked_insecure_and_tampered_links_are_rejected(): void
    {
        [$user, , , $artifact, $token] = $this->documentScenario();
        $url = $this->issueDownloadUrl($token, $artifact);

        $manipulated = substr($url, 0, -1).($url[strlen($url) - 1] === 'a' ? 'b' : 'a');
        $this->flushHeaders();
        $this->withToken($token)->get($manipulated)->assertStatus(404);

        $grant = GraphqlDocumentDownloadGrant::query()->latest('id')->firstOrFail();
        $grant->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->flushHeaders();
        $this->withToken($token)->get($url)
            ->assertStatus(410)
            ->assertHeader('X-Download-Rejection', 'grant_expired');

        $freshUrl = $this->issueDownloadUrl($token, $artifact);
        $freshGrant = GraphqlDocumentDownloadGrant::query()->latest('id')->firstOrFail();
        $freshGrant->forceFill(['revoked_at' => now()])->save();
        $this->flushHeaders();
        $this->withToken($token)->get($freshUrl)
            ->assertStatus(410)
            ->assertHeader('X-Download-Rejection', 'grant_revoked');

        $tamperedUrl = $this->issueDownloadUrl($token, $artifact);
        Storage::put($artifact->path, 'Manipuliert');
        $this->flushHeaders();
        $this->withToken($token)->get($tamperedUrl)
            ->assertStatus(409)
            ->assertHeader('X-Download-Rejection', 'integrity_failed');
        self::assertStringNotContainsString('Manipuliert', (string) $this->withToken($token)->get($tamperedUrl)->getContent());

        $this->flushHeaders();
        $this->withToken($token)->get('http://localhost'.(string) parse_url($tamperedUrl, PHP_URL_PATH))
            ->assertStatus(403)
            ->assertHeader('X-Download-Rejection', 'insecure_transport');
    }

    public function test_bearer_only_links_require_explicit_content_and_global_opt_in(): void
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id]);
        $service = $this->quietService(['city_id' => $city->id, 'event_class' => 'service']);
        $artifact = $this->documentArtifact(
            'Freigegebener Inhalt',
            ['allow_unauthenticated_download' => true],
            'service',
            $this->keyString($service->getKey()),
            null,
        );
        $token = $this->graphqlPersonalToken($user, [GraphqlScope::DOCUMENTS_READ]);
        $url = $this->issueDownloadUrl($token, $artifact);

        $this->flushHeaders();
        $this->get($url)->assertStatus(401);

        config(['graphql.downloads.bearer_only_allowed' => true]);
        $this->flushHeaders();
        $this->get($url)->assertOk();
    }

    public function test_organization_service_account_can_only_issue_and_redeem_org_documents(): void
    {
        $city = City::factory()->createOne();
        $foreignCity = City::factory()->createOne();
        $admin = $this->graphqlUser([$city->id]);
        $admin->cities()->syncWithoutDetaching([$city->id => ['permission' => 'a']]);
        $organization = Organization::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'parish',
            'name' => 'Organisation',
            'legacy_city_id' => $city->id,
        ]);
        $service = $this->quietService(['city_id' => $city->id, 'event_class' => 'service']);
        $foreignService = $this->quietService(['city_id' => $foreignCity->id, 'event_class' => 'service']);
        $artifact = $this->documentArtifact('Org-Datei', [], 'service', $this->keyString($service->getKey()));
        $foreignArtifact = $this->documentArtifact('Fremd-Datei', [], 'service', $this->keyString($foreignService->getKey()));

        $registration = app(OAuthClientService::class)->registerOrganizationClient(
            $admin,
            $organization,
            'Org-Client',
            [GraphqlScope::DOCUMENTS_READ->value],
        );
        $secret = $registration->plainSecret;
        self::assertIsString($secret);
        $this->flushHeaders();
        $tokenResponse = $this->withHeaders([
            'Authorization' => 'Basic '.base64_encode($registration->client->client_id.':'.$secret),
        ])->postJson(route('oauth.token'), [
            'grant_type' => 'client_credentials',
            'scope' => 'documents:read',
        ])->assertOk();
        $accessToken = $tokenResponse->json('access_token');
        self::assertIsString($accessToken);

        $documentId = GraphqlIdCodec::encode('document', $artifact->uuid);
        $orgResponse = $this->graphqlRequest($accessToken, '
            query($id: ID!) { document(id: $id) { id download { url } } }
        ', ['id' => $documentId])->assertOk();
        $url = $orgResponse->json('data.document.download.url');
        self::assertIsString($url);
        $this->flushHeaders();
        $download = $this->withToken($accessToken)->get($url)->assertOk();
        self::assertSame('Org-Datei', $download->streamedContent());

        $foreignId = GraphqlIdCodec::encode('document', $foreignArtifact->uuid);
        $this->graphqlRequest($accessToken, 'query($id: ID!) { document(id: $id) { id } }', ['id' => $foreignId])
            ->assertOk()
            ->assertJsonPath('data.document', null);

        $grant = GraphqlDocumentDownloadGrant::query()->latest('id')->firstOrFail();
        $this->flushHeaders();
        $this->withHeaders([
            'Authorization' => 'Basic '.base64_encode($registration->client->client_id.':'.$secret),
        ])->postJson(route('oauth.revoke'), ['token' => $accessToken])->assertOk();
        self::assertNotNull($grant->refresh()->revoked_at);
        $this->flushHeaders();
        $this->withToken($accessToken)->get($url)
            ->assertStatus(410)
            ->assertHeader('X-Download-Rejection', 'grant_revoked');
        self::assertSame(1, DB::table('oauth_clients')->where('id', $registration->client->id)->count());
    }

    public function test_personal_token_deletion_revokes_download_grants(): void
    {
        [$user, , , $artifact, $token] = $this->documentScenario();
        $url = $this->issueDownloadUrl($token, $artifact);
        $grant = GraphqlDocumentDownloadGrant::query()->latest('id')->firstOrFail();
        $personal = PersonalAccessToken::findToken($token);
        self::assertNotNull($personal);
        $this->flushHeaders();
        $this->actingAs($user)->delete(route('tokens.destroy', ['token' => $personal->id]))
            ->assertRedirect(route('tokens.index'));
        self::assertNotNull($grant->refresh()->revoked_at);
        $this->flushHeaders();
        $this->withToken($token)->get($url)
            ->assertStatus(410)
            ->assertHeader('X-Download-Rejection', 'grant_revoked');
    }

    public function test_integrity_failure_is_not_audited_as_successful_redemption(): void
    {
        [, , , $artifact, $token] = $this->documentScenario();
        $url = $this->issueDownloadUrl($token, $artifact);
        $grant = GraphqlDocumentDownloadGrant::query()->latest('id')->firstOrFail();
        Storage::put($artifact->path, 'Manipuliert');
        $logs = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$logs): void {
            $logs[] = serialize([$event->level, $event->message, $event->context]);
        });
        $this->flushHeaders();
        $this->withToken($token)->get($url)
            ->assertStatus(409)
            ->assertHeader('X-Download-Rejection', 'integrity_failed');
        $serialized = implode("\n", $logs);
        self::assertStringContainsString('integrity_failed', $serialized);
        self::assertStringNotContainsString('api.graphql.download.redeemed', $serialized);
        self::assertNull($grant->refresh()->redeemed_at);
    }

    public function test_expired_revoked_and_bearer_only_downloads_audit_the_stored_grant_assignment(): void
    {
        [$user, , , $artifact, $token] = $this->documentScenario();
        $issuedLogs = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$issuedLogs): void {
            $issuedLogs[] = $event;
        });
        $url = $this->issueDownloadUrl($token, $artifact);
        $grant = GraphqlDocumentDownloadGrant::query()->latest('id')->firstOrFail();
        $issuedContext = null;
        foreach ($issuedLogs as $event) {
            if ($event->message === 'api.graphql.download.issued') {
                $issuedContext = $event->context;
            }
        }
        self::assertIsArray($issuedContext);
        self::assertNotEmpty($issuedContext['actor_ref'] ?? null);
        self::assertNotEmpty($issuedContext['client_ref'] ?? null);

        $grant->forceFill(['expires_at' => now()->subMinute()])->save();
        $rejectedLogs = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$rejectedLogs): void {
            if ($event->message === 'api.graphql.download.rejected') {
                $rejectedLogs[] = $event;
            }
        });
        $this->flushHeaders();
        $this->withToken($token)->get($url)->assertStatus(410);
        $expired = end($rejectedLogs);
        self::assertNotFalse($expired);
        self::assertSame($issuedContext['actor_ref'], $expired->context['actor_ref'] ?? null);
        self::assertSame($issuedContext['client_ref'], $expired->context['client_ref'] ?? null);
        $expiredActorRef = $expired->context['actor_ref'] ?? null;
        self::assertIsString($expiredActorRef);
        self::assertNotSame((string) $user->id, $expiredActorRef);
        self::assertMatchesRegularExpression('/^[a-f0-9]{16}$/', $expiredActorRef);
        self::assertStringNotContainsString($token, serialize($expired->context));
        self::assertStringNotContainsString($url, serialize($expired->context));

        $revokedUrl = $this->issueDownloadUrl($token, $artifact);
        $revokedGrant = GraphqlDocumentDownloadGrant::query()->latest('id')->firstOrFail();
        $revokedGrant->forceFill(['revoked_at' => now()])->save();
        $this->flushHeaders();
        $this->withToken($token)->get($revokedUrl)
            ->assertStatus(410)
            ->assertHeader('X-Download-Rejection', 'grant_revoked');
        $revoked = end($rejectedLogs);
        self::assertNotFalse($revoked);
        self::assertSame($issuedContext['actor_ref'], $revoked->context['actor_ref'] ?? null);
        self::assertSame($issuedContext['client_ref'], $revoked->context['client_ref'] ?? null);
        self::assertStringNotContainsString($token, serialize($revoked->context));
        self::assertStringNotContainsString($revokedUrl, serialize($revoked->context));

        $city = City::factory()->createOne();
        $bearerUser = $this->graphqlUser([$city->id]);
        $service = $this->quietService(['city_id' => $city->id, 'event_class' => 'service']);
        $bearerArtifact = $this->documentArtifact(
            'Bearer-Inhalt',
            ['allow_unauthenticated_download' => true],
            'service',
            $this->keyString($service->getKey()),
            null,
        );
        $bearerToken = $this->graphqlPersonalToken($bearerUser, [GraphqlScope::DOCUMENTS_READ]);
        config(['graphql.downloads.bearer_only_allowed' => true]);
        $bearerUrl = $this->issueDownloadUrl($bearerToken, $bearerArtifact);
        $redeemedLogs = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$redeemedLogs): void {
            if ($event->message === 'api.graphql.download.redeemed') {
                $redeemedLogs[] = $event;
            }
        });
        $this->flushHeaders();
        $this->get($bearerUrl)->assertOk();
        $redeemed = end($redeemedLogs);
        self::assertNotFalse($redeemed);
        self::assertNotEmpty($redeemed->context['actor_ref'] ?? null);
        self::assertNotEmpty($redeemed->context['client_ref'] ?? null);
        self::assertStringNotContainsString($bearerToken, serialize($redeemed->context));
        self::assertStringNotContainsString($bearerUrl, serialize($redeemed->context));
    }

    public function test_download_boolean_configuration_handles_string_values(): void
    {
        $downloadService = app(DocumentDownloadService::class);
        config(['graphql.downloads.require_https' => '1']);
        self::assertTrue($downloadService->requireHttps());
        config(['graphql.downloads.require_https' => '0']);
        self::assertFalse($downloadService->requireHttps());
        config(['graphql.downloads.require_https' => 'false']);
        self::assertFalse($downloadService->requireHttps());
        config(['graphql.downloads.require_https' => 'ungueltig']);
        self::assertTrue($downloadService->requireHttps());
        config(['graphql.downloads.require_https' => '']);
        self::assertTrue($downloadService->requireHttps());
        config(['graphql.downloads.require_https' => ' ']);
        self::assertTrue($downloadService->requireHttps());
        config(['graphql.downloads.require_https' => "\t\n "]);
        self::assertTrue($downloadService->requireHttps());
        config(['graphql.downloads.require_https' => null]);
        self::assertTrue($downloadService->requireHttps());
        config(['graphql.downloads.require_https' => true]);

        $city = City::factory()->createOne();
        $service = $this->quietService(['city_id' => $city->id, 'event_class' => 'service']);
        $artifact = $this->documentArtifact('Inhalt', ['allow_unauthenticated_download' => true], 'service', $this->keyString($service->getKey()));
        config(['graphql.downloads.bearer_only_allowed' => '1']);
        self::assertTrue(app(DocumentDownloadService::class)->allowsBearerOnly($artifact));
        config(['graphql.downloads.bearer_only_allowed' => '0']);
        self::assertFalse(app(DocumentDownloadService::class)->allowsBearerOnly($artifact));
        config(['graphql.downloads.bearer_only_allowed' => '']);
        self::assertFalse(app(DocumentDownloadService::class)->allowsBearerOnly($artifact));
        config(['graphql.downloads.bearer_only_allowed' => ' ']);
        self::assertFalse(app(DocumentDownloadService::class)->allowsBearerOnly($artifact));
        config(['graphql.downloads.bearer_only_allowed' => null]);
        self::assertFalse(app(DocumentDownloadService::class)->allowsBearerOnly($artifact));
        config(['graphql.downloads.bearer_only_allowed' => false]);
    }

    public function test_permission_change_revokes_existing_download_grants(): void
    {
        [$user, $city, , $artifact, $token] = $this->documentScenario();
        $url = $this->issueDownloadUrl($token, $artifact);
        $grant = GraphqlDocumentDownloadGrant::query()->latest('id')->firstOrFail();
        $admin = $this->graphqlUser([$city->id]);
        $admin->cities()->syncWithoutDetaching([$city->id => ['permission' => 'a']]);
        app(UserAccessService::class)->updateCityPermissions($user, [$city->id => 'w'], $admin);
        self::assertNotNull($grant->refresh()->revoked_at);
        $this->flushHeaders();
        $this->withToken($token)->get($url)
            ->assertStatus(410)
            ->assertHeader('X-Download-Rejection', 'grant_revoked');
    }

    public function test_document_access_is_cached_across_repeated_aliases(): void
    {
        $city = City::factory()->createOne();
        $admin = $this->graphqlUser([$city->id]);
        $admin->cities()->syncWithoutDetaching([$city->id => ['permission' => 'a']]);
        $organization = Organization::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'parish',
            'name' => 'Organisation Cache',
            'legacy_city_id' => $city->id,
        ]);
        $service = $this->quietService(['city_id' => $city->id, 'event_class' => 'service']);
        $artifact = $this->documentArtifact('Cache-Inhalt', [], 'service', $this->keyString($service->getKey()));
        $token = $this->graphqlServiceAccountToken($admin, $organization, [GraphqlScope::DOCUMENTS_READ]);
        $documentId = GraphqlIdCodec::encode('document', $artifact->uuid);
        $countQueries = function (string $query) use ($token): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->graphqlRequest($token, $query)->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();
            DB::flushQueryLog();

            return $count;
        };
        $single = $countQueries('query { document(id: "'.$documentId.'") { id } }');
        $multiple = $countQueries(
            'query {'
            .' a: document(id: "'.$documentId.'") { id }'
            .' b: document(id: "'.$documentId.'") { id }'
            .' c: document(id: "'.$documentId.'") { id }'
            .' d: document(id: "'.$documentId.'") { id }'
            .'}',
        );
        self::assertGreaterThan(0, $single);
        self::assertSame($single + 3, $multiple);
    }

    /**
     * Erzeugt einen Standard-Dokumentfall mit Gemeinde, Gottesdienst und Token.
     *
     * @return array{0: User, 1: City, 2: Service, 3: DocumentArtifact, 4: string}
     */
    private function documentScenario(): array
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id]);
        $service = $this->quietService(['city_id' => $city->id, 'event_class' => 'service']);
        $artifact = $this->documentArtifact(
            'Vertraulicher Inhalt',
            [],
            'service',
            $this->keyString($service->getKey()),
            null,
        );
        $token = $this->graphqlPersonalToken($user, [GraphqlScope::DOCUMENTS_READ]);

        return [$user, $city, $service, $artifact, $token];
    }

    /**
     * Fragt einen signierten Downloadlink über GraphQL ab.
     */
    private function issueDownloadUrl(string $token, DocumentArtifact $artifact): string
    {
        $documentId = GraphqlIdCodec::encode('document', $artifact->uuid);
        $response = $this->graphqlRequest($token, '
            query($id: ID!) { document(id: $id) { download { url expiresAt } } }
        ', ['id' => $documentId])->assertOk();
        $url = $response->json('data.document.download.url');
        self::assertIsString($url);
        self::assertStringStartsWith('https://', $url);

        return $url;
    }
}
