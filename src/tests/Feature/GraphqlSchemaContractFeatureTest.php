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

use App\Calendar\Enums\CalendarEntryVisibility;
use App\GraphQL\Auth\GraphqlScope;
use App\GraphQL\Contract\GraphqlContractChecker;
use App\GraphQL\GraphqlSchemaFactory;
use App\GraphQL\Support\GraphqlIdCodec;
use App\Models\Calendar\CalendarEntry;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Places\City;
use App\Models\Tag;
use App\Services\DocumentArtifactService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\GraphqlApiTestHelpers;
use Tests\TestCase;

/**
 * Prüft das veröffentlichte Schema, Referenzabfragen und die Introspection-Regel.
 */
final class GraphqlSchemaContractFeatureTest extends TestCase
{
    use GraphqlApiTestHelpers;
    use RefreshDatabase;

    public function test_runtime_schema_matches_versioned_sdl_and_has_no_write_roots(): void
    {
        $factory = app(GraphqlSchemaFactory::class);
        $schema = $factory->build();

        self::assertNull($schema->getMutationType());
        self::assertNull($schema->getSubscriptionType());
        $queryType = $schema->getQueryType();
        self::assertNotNull($queryType);
        $fields = $queryType->getFields();
        self::assertArrayHasKey('apiVersion', $fields);
        self::assertArrayHasKey('calendarEntries', $fields);
        self::assertArrayHasKey('services', $fields);
        self::assertArrayHasKey('places', $fields);
        self::assertArrayHasKey('organizations', $fields);
        self::assertArrayHasKey('document', $fields);

        $sdl = file_get_contents(base_path('graphql/schema-v1.graphql'));
        self::assertIsString($sdl);
        $checker = new GraphqlContractChecker;
        self::assertSame([], $checker->compareRuntimeToSdl($schema, $sdl));
    }

    public function test_reference_queries_are_productively_executable_with_explicit_fields(): void
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id]);
        $location = Location::factory()->createOne(['city_id' => $city->id, 'name' => 'Kirche']);
        $tag = Tag::factory()->createOne(['name' => 'Gottesdienst']);
        $organization = Organization::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'parish',
            'name' => 'Kirchengemeinde',
            'legacy_city_id' => $city->id,
        ]);
        $service = $this->graphqlService($city, $location, [$user], [$tag], null, 'Referenzgottesdienst');
        $entry = CalendarEntry::query()
            ->where('source_type', 'service')
            ->where('source_id', $this->keyString($service->getKey()))
            ->first();
        self::assertNotNull($entry);
        $artifact = $this->documentArtifact(
            'Referenzdatei',
            [],
            'service',
            $this->keyString($service->getKey()),
            $user->id,
            'report',
            'text/plain',
        );
        $artifactId = GraphqlIdCodec::encode('document', $artifact->uuid);
        $token = $this->graphqlPersonalToken($user, [
            GraphqlScope::CALENDARS_READ,
            GraphqlScope::SERVICES_READ,
            GraphqlScope::PLACES_READ,
            GraphqlScope::ORGANIZATIONS_READ,
            GraphqlScope::DOCUMENTS_READ,
        ]);

        $response = $this->graphqlRequest($token, '
            query($documentId: ID!) {
              apiVersion
              viewer { subjectType scopes organization { id name type } }
              calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z", first: 5) {
                nodes { id uid title sourceType startsAt endsAt allDay timezone status busy }
                pageInfo { hasNextPage endCursor }
              }
              services(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z", first: 5) {
                nodes { id title date time allDay place { name } organization { name } participants { person { displayName } role } tags { name } }
                pageInfo { hasNextPage endCursor }
              }
              places(first: 5) { nodes { id name cityName } pageInfo { hasNextPage endCursor } }
              organizations(first: 5) { nodes { id name type } pageInfo { hasNextPage endCursor } }
              document(id: $documentId) { id filename kind mimeType size checksum createdAt }
            }
        ', ['documentId' => $artifactId])->assertOk();

        self::assertSame('1.0.0', $response->json('data.apiVersion'));
        self::assertSame('user', $response->json('data.viewer.subjectType'));
        self::assertNotEmpty($response->json('data.calendarEntries.nodes'));
        self::assertNotEmpty($response->json('data.services.nodes'));
        self::assertSame('Kirche', $response->json('data.places.nodes.0.name'));
        self::assertSame('Kirchengemeinde', $response->json('data.organizations.nodes.0.name'));
        self::assertSame('Referenzdatei', app(DocumentArtifactService::class)->read($artifact));
        self::assertSame('report', $response->json('data.document.kind'));
        self::assertSame('text/plain', $response->json('data.document.mimeType'));
        self::assertSame((string) strlen('Referenzdatei'), $response->json('data.document.size'));
        self::assertSame(hash('sha256', 'Referenzdatei'), $response->json('data.document.checksum'));
        self::assertStringNotContainsString($artifact->path, (string) $response->getContent());
        self::assertStringNotContainsString('/api/graphql/v1/downloads', (string) $response->getContent());
        self::assertNotSame('', (string) $organization->uuid);
        self::assertSame(CalendarEntryVisibility::PUBLIC, $entry->visibility);
    }

    public function test_introspection_is_disabled_by_default_and_only_available_when_explicitly_enabled(): void
    {
        $user = $this->graphqlUser();
        $token = $this->graphqlPersonalToken($user, [GraphqlScope::CALENDARS_READ]);

        $this->graphqlRequest($token, '{ __schema { queryType { name } } }')
            ->assertStatus(400)
            ->assertJsonPath('errors.0.extensions.code', 'INTROSPECTION_DISABLED');

        config(['graphql.introspection.enabled' => true]);
        $this->graphqlRequest($token, '{ __schema { queryType { name } } }')
            ->assertOk()
            ->assertJsonPath('data.__schema.queryType.name', 'Query');
    }
}
