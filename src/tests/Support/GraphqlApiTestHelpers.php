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

namespace Tests\Support;

use App\Calendar\Enums\CalendarEntryVisibility;
use App\GraphQL\Auth\GraphqlScope;
use App\GraphQL\Auth\OAuthClientService;
use App\GraphQL\Auth\OAuthTokenService;
use App\Models\Calendar\CalendarEntry;
use App\Models\DocumentArtifact;
use App\Models\GraphqlDocumentDownloadGrant;
use App\Models\Location;
use App\Models\OAuthAccessToken;
use App\Models\OAuthAuthorizationCode;
use App\Models\OAuthClient;
use App\Models\OAuthRefreshToken;
use App\Models\Organization;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Models\Tag;
use App\Services\DocumentArtifactService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Testhilfen für authentifizierte GraphQL-, OAuth- und Downloadprüfungen.
 */
trait GraphqlApiTestHelpers
{
    /**
     * Erzeugt einen offiziellen Benutzer mit optionalen Gemeindeberechtigungen.
     *
     * @param  list<int|string>  $cityIds  Gemeinden mit Leserecht.
     * @param  array<string, mixed>  $attributes  Zusätzliche Benutzerattribute.
     */
    protected function graphqlUser(array $cityIds = [], array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'is_official_user' => true,
            'is_locked' => false,
        ], $attributes));
        foreach ($cityIds as $cityId) {
            $user->cities()->attach($cityId, ['permission' => 'r']);
        }

        return $user;
    }

    /**
     * Erzeugt ein persönliches Sanctum-Token mit den angegebenen Lesescopes.
     *
     * @param  list<string>|list<GraphqlScope>  $scopes  Lesescopes.
     */
    protected function graphqlPersonalToken(User $user, array $scopes): string
    {
        $abilities = [];
        foreach ($scopes as $scope) {
            $abilities[] = $scope instanceof GraphqlScope ? $scope->value : $scope;
        }

        return $user->createToken('GraphQL-Test', $abilities)->plainTextToken;
    }

    /**
     * Erzeugt ein OAuth-Dienstkonto-Token für eine Organisation.
     *
     * @param  list<string>|list<GraphqlScope>  $scopes  Lesescopes.
     */
    protected function graphqlServiceAccountToken(User $actor, Organization $organization, array $scopes): string
    {
        $values = [];
        foreach ($scopes as $scope) {
            $values[] = $scope instanceof GraphqlScope ? $scope->value : $scope;
        }
        $registration = app(OAuthClientService::class)->registerOrganizationClient(
            $actor,
            $organization,
            'GraphQL-Test-'.$organization->uuid,
            $values,
        );
        if ($registration->plainSecret === null) {
            throw new \RuntimeException('Organisationsclient benötigt ein Secret.');
        }

        return app(OAuthTokenService::class)->issueClientCredentials(
            $registration->client->client_id,
            $registration->plainSecret,
            implode(' ', $values),
        )->accessToken;
    }

    /**
     * Erzeugt einen persönlichen OAuth-Client samt Tokenfamilie, Autorisierungscode und Downloadfreigaben.
     *
     * @return array{
     *     client: OAuthClient,
     *     artifact: DocumentArtifact,
     *     access: OAuthAccessToken,
     *     refresh: OAuthRefreshToken,
     *     code: OAuthAuthorizationCode,
     *     grant: GraphqlDocumentDownloadGrant,
     *     raw_access: string,
     *     raw_refresh: string,
     *     raw_code: string,
     *     personal_token: string,
     *     personal_id: int,
     *     personal_grant: GraphqlDocumentDownloadGrant
     * } Fixture-Objekte und Klartextwerte für Widerrufs- und Downloadtests.
     */
    protected function oauthFixtureForUser(User $user, string $label = 'fixture'): array
    {
        $registration = app(OAuthClientService::class)->registerUserClient(
            $user,
            'Fixture-Client-'.$label,
            ['https://client.example/cb'],
            [GraphqlScope::CALENDARS_READ->value, GraphqlScope::DOCUMENTS_READ->value],
        );
        $client = $registration->client;
        self::assertInstanceOf(OAuthClient::class, $client);
        $artifact = $this->documentArtifact('Fixture-Inhalt', [], null, null, $user->id);
        $rawAccess = 'pp_at_fixture_'.bin2hex(random_bytes(16));
        $rawRefresh = 'pp_rt_fixture_'.bin2hex(random_bytes(16));
        $rawCode = 'pp_ac_fixture_'.bin2hex(random_bytes(16));
        $familyId = bin2hex(random_bytes(8));
        $access = OAuthAccessToken::query()->create([
            'token_hash' => hash('sha256', $rawAccess),
            'family_id' => $familyId,
            'oauth_client_id' => $client->id,
            'user_id' => $user->id,
            'scopes' => [GraphqlScope::CALENDARS_READ->value, GraphqlScope::DOCUMENTS_READ->value],
            'expires_at' => now()->addMinutes(15),
        ]);
        $refresh = OAuthRefreshToken::query()->create([
            'token_hash' => hash('sha256', $rawRefresh),
            'family_id' => $familyId,
            'oauth_client_id' => $client->id,
            'user_id' => $user->id,
            'scopes' => [GraphqlScope::CALENDARS_READ->value, GraphqlScope::DOCUMENTS_READ->value],
            'expires_at' => now()->addDays(30),
        ]);
        $code = OAuthAuthorizationCode::query()->create([
            'code_hash' => hash('sha256', $rawCode),
            'oauth_client_id' => $client->id,
            'user_id' => $user->id,
            'redirect_uri' => 'https://client.example/cb',
            'scopes' => [GraphqlScope::CALENDARS_READ->value],
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $rawCode, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'expires_at' => now()->addMinutes(5),
        ]);
        $grant = GraphqlDocumentDownloadGrant::query()->create([
            'token_hash' => hash('sha256', 'grant-'.$label.'-'.bin2hex(random_bytes(8))),
            'document_artifact_id' => $artifact->id,
            'auth_context_hash' => str_repeat('a', 64),
            'auth_token_type' => 'oauth_access',
            'auth_token_id' => $access->id,
            'user_id' => $user->id,
            'oauth_client_id' => $client->id,
            'expires_at' => now()->addMinutes(5),
        ]);
        $personal = $user->createToken('Fixture-Personal-'.$label, [GraphqlScope::CALENDARS_READ->value]);
        $personalIdRaw = $personal->accessToken->getKey();
        $personalId = is_int($personalIdRaw) || is_string($personalIdRaw) ? (int) $personalIdRaw : 0;
        $personalGrant = GraphqlDocumentDownloadGrant::query()->create([
            'token_hash' => hash('sha256', 'personal-grant-'.$label.'-'.bin2hex(random_bytes(8))),
            'document_artifact_id' => $artifact->id,
            'auth_context_hash' => str_repeat('b', 64),
            'auth_token_type' => 'personal_access',
            'auth_token_id' => $personalId,
            'user_id' => $user->id,
            'expires_at' => now()->addMinutes(5),
        ]);

        return [
            'client' => $client,
            'artifact' => $artifact,
            'access' => $access,
            'refresh' => $refresh,
            'code' => $code,
            'grant' => $grant,
            'raw_access' => $rawAccess,
            'raw_refresh' => $rawRefresh,
            'raw_code' => $rawCode,
            'personal_token' => $personal->plainTextToken,
            'personal_id' => $personalId,
            'personal_grant' => $personalGrant,
        ];
    }

    /**
     * Führt eine GraphQL-Anfrage mit optionalem Bearer-Token aus.
     *
     * @param  array<string, mixed>|null  $variables  GraphQL-Variablen.
     * @param  array<string, string>  $headers  Zusätzliche Header.
     * @return TestResponse<Response> Antwort.
     */
    protected function graphqlRequest(
        ?string $token,
        string $query,
        ?array $variables = null,
        array $headers = [],
    ): TestResponse {
        $this->flushHeaders();
        $request = $this;
        if ($token !== null) {
            $request = $request->withToken($token);
        }
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $request->postJson(route('graphql.v1'), array_filter([
            'query' => $query,
            'variables' => $variables,
        ], static fn (mixed $value): bool => $value !== null));
    }

    /**
     * Erzeugt einen einfachen Kalendereintrag im zentralen Read Model.
     *
     * @param  list<int|string>  $cityIds  Zugeordnete Gemeinden.
     * @param  array<string, mixed>  $attributes  Überschreibende Attribute.
     */
    protected function calendarEntry(
        array $cityIds,
        CalendarEntryVisibility $visibility = CalendarEntryVisibility::INTERNAL,
        array $attributes = [],
    ): CalendarEntry {
        $title = is_string($attributes['title'] ?? null) ? $attributes['title'] : 'Eintrag';
        $entry = CalendarEntry::query()->create(array_merge([
            'uuid' => (string) Str::uuid(),
            'source_type' => 'service',
            'source_id' => (string) fake()->unique()->numberBetween(1000, 999999),
            'source_key' => '',
            'type' => 'service',
            'title' => $title,
            'description' => 'Beschreibung',
            'location' => 'Ort',
            'starts_at' => CarbonImmutable::parse('2026-06-14 08:30:00', 'Europe/Berlin')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-06-14 09:30:00', 'Europe/Berlin')->utc(),
            'all_day' => false,
            'timezone' => 'Europe/Berlin',
            'status' => 'confirmed',
            'busy' => true,
            'visibility' => $visibility->value,
            'categories' => ['Gottesdienst'],
            'revision' => 1,
            'content_hash' => hash('sha256', $title.(string) microtime(true)),
        ], $attributes));
        $entry->cities()->sync($cityIds);

        return $entry;
    }

    /**
     * Erzeugt einen Gottesdienst samt passendem Kalender-Read-Model-Eintrag.
     *
     * @param  list<User>  $participants  Mitwirkende.
     * @param  list<Tag>  $tags  Tags.
     */
    protected function graphqlService(
        City $city,
        ?Location $location = null,
        array $participants = [],
        array $tags = [],
        ?CarbonImmutable $startsAt = null,
        string $title = 'Gottesdienst',
    ): Service {
        $start = $startsAt ?? CarbonImmutable::parse('2026-06-14 08:30:00', 'Europe/Berlin');
        $service = $this->quietService([
            'city_id' => $city->id,
            'location_id' => $location?->id,
            'title' => $title,
            'description' => 'Gottesdienstbeschreibung',
            'date' => $start->copy()->utc(),
            'time' => $start->format('H:i'),
            'end' => $start->copy()->addHour()->utc(),
            'event_class' => 'service',
            'is_allday' => false,
        ]);
        foreach ($participants as $participant) {
            $service->participants()->attach($participant->id, ['category' => 'P']);
        }
        foreach ($tags as $tag) {
            $service->tags()->attach($tag->id);
        }
        $entry = $this->calendarEntry(
            [$city->id],
            CalendarEntryVisibility::PUBLIC,
            [
                'source_type' => 'service',
                'source_id' => $this->keyString($service->getKey()),
                'title' => $title,
                'starts_at' => $start->utc(),
                'ends_at' => $start->copy()->addHour()->utc(),
            ],
        );
        if ($location !== null) {
            $entry->locations()->sync([$location->id]);
        }
        if ($tags !== []) {
            $tagIds = [];
            foreach ($tags as $tag) {
                $tagIds[] = $tag->getKey();
            }
            $entry->tags()->sync($tagIds);
        }
        if ($participants !== []) {
            $pivot = [];
            foreach ($participants as $participant) {
                $pivot[$participant->id] = ['role' => 'participant'];
            }
            $entry->users()->sync($pivot);
        }

        return $service;
    }

    /**
     * Speichert ein privates Dokumentartefakt im Testobjektspeicher.
     *
     * @param  array<string, mixed>  $snapshot  Metadatensnapshot.
     */
    protected function documentArtifact(
        string $content = 'Dokumentinhalt',
        array $snapshot = [],
        ?string $ownerType = null,
        ?string $ownerId = null,
        ?int $createdBy = null,
        string $kind = 'report',
        string $mimeType = 'text/plain',
    ): DocumentArtifact {
        return app(DocumentArtifactService::class)->store(
            $content,
            $kind,
            $mimeType,
            $snapshot,
            $ownerType,
            $ownerId,
            $createdBy,
        );
    }

    /**
     * Extrahiert den ersten Fehlercode aus einer GraphQL-Antwort.
     *
     * @param  TestResponse<Response>  $response  Antwort.
     */
    protected function graphqlErrorCode(TestResponse $response): ?string
    {
        $errors = $response->json('errors');
        if (! is_array($errors)) {
            return null;
        }
        $first = $errors[0] ?? null;
        if (! is_array($first) || ! is_array($first['extensions'] ?? null)) {
            return null;
        }
        $code = $first['extensions']['code'] ?? null;

        return is_string($code) ? $code : null;
    }

    /**
     * Erzeugt einen Gottesdienst ohne Modellereignisse/Projektion für Testfixtures.
     *
     * @param  array<string, mixed>  $attributes  Modellattribute.
     */
    protected function quietService(array $attributes): Service
    {
        $service = Service::factory()->make($attributes);
        $service->saveQuietly();

        return $service;
    }

    /**
     * Wandelt eine skalare Kennung sicher in Text um.
     */
    protected function keyString(mixed $value): string
    {
        return is_int($value) || is_string($value) ? (string) $value : '';
    }

    /**
     * Liefert den ersten Fehler einer GraphQL-Antwort als Array.
     *
     * @param  TestResponse<Response>  $response  Antwort.
     * @return array<string, mixed>
     */
    protected function firstGraphqlError(TestResponse $response): array
    {
        $errors = $response->json('errors');
        if (! is_array($errors) || ! is_array($errors[0] ?? null)) {
            return [];
        }
        $result = [];
        foreach ($errors[0] as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }

    /**
     * Liefert die Extensions des ersten GraphQL-Fehlers.
     *
     * @param  TestResponse<Response>  $response  Antwort.
     * @return array<string, mixed>
     */
    protected function firstGraphqlErrorExtensions(TestResponse $response): array
    {
        $error = $this->firstGraphqlError($response);
        $extensions = $error['extensions'] ?? null;
        if (! is_array($extensions)) {
            return [];
        }
        $result = [];
        foreach ($extensions as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }

    /**
     * Erzeugt einen Cache-Schlüssel für die Testisolation.
     */
    protected function uniqueGraphqlKey(string $prefix): string
    {
        return $prefix.'-'.Str::uuid()->toString();
    }
}
