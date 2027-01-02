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
use App\GraphQL\Support\GraphqlIdCodec;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Places\City;
use App\Models\Tag;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\GraphqlApiTestHelpers;
use Tests\TestCase;

/**
 * Prüft autorisierte Kalender-/Gottesdienstabfragen, Filter, Pagination, Datenschutz und N+1.
 */
final class GraphqlCalendarQueryFeatureTest extends TestCase
{
    use GraphqlApiTestHelpers;
    use RefreshDatabase;

    public function test_calendar_entries_are_filtered_by_current_user_rights_and_filters_cannot_expand(): void
    {
        $cityA = City::factory()->createOne();
        $cityB = City::factory()->createOne();
        $user = $this->graphqlUser([$cityA->id]);
        $other = $this->graphqlUser([$cityB->id]);
        $this->calendarEntry([$cityA->id], CalendarEntryVisibility::PUBLIC, ['title' => 'Öffentlich A']);
        $this->calendarEntry([$cityA->id], CalendarEntryVisibility::INTERNAL, ['title' => 'Intern A']);
        $this->calendarEntry([$cityB->id], CalendarEntryVisibility::INTERNAL, ['title' => 'Intern B']);
        $ownPrivate = $this->calendarEntry([$cityA->id], CalendarEntryVisibility::PRIVATE, ['title' => 'Privat eigen']);
        $ownPrivate->users()->attach($user->id, ['role' => 'participant']);
        $foreignPrivate = $this->calendarEntry([$cityA->id], CalendarEntryVisibility::PRIVATE, ['title' => 'Privat fremd']);
        $foreignPrivate->users()->attach($other->id, ['role' => 'participant']);
        $token = $this->graphqlPersonalToken($user, [GraphqlScope::CALENDARS_READ]);

        $response = $this->graphqlRequest($token, '
            query {
              calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") {
                nodes { id uid title description startsAt endsAt status busy categories }
              }
            }
        ')->assertOk();
        $titles = $this->nodeTitles($response->json('data.calendarEntries.nodes'));
        self::assertContains('Öffentlich A', $titles);
        self::assertContains('Intern A', $titles);
        self::assertContains('Privat eigen', $titles);
        self::assertNotContains('Intern B', $titles);
        self::assertNotContains('Privat fremd', $titles);

        $foreignId = GraphqlIdCodec::encode('city', $cityB->id);
        $filtered = $this->graphqlRequest($token, '
            query($city: ID!) {
              calendarEntries(
                from: "2026-06-01T00:00:00Z",
                to: "2026-06-30T23:59:59Z",
                filter: { cityIds: [$city] }
              ) { nodes { title } }
            }
        ', ['city' => $foreignId])->assertOk();
        self::assertSame([], $filtered->json('data.calendarEntries.nodes'));

        $ownId = GraphqlIdCodec::encode('calendarEntry', $ownPrivate->uuid);
        $foreignEntryId = GraphqlIdCodec::encode('calendarEntry', $foreignPrivate->uuid);
        $this->graphqlRequest($token, 'query($id: ID!) { calendarEntry(id: $id) { title } }', ['id' => $ownId])
            ->assertOk()
            ->assertJsonPath('data.calendarEntry.title', 'Privat eigen');
        $this->graphqlRequest($token, 'query($id: ID!) { calendarEntry(id: $id) { title } }', ['id' => $foreignEntryId])
            ->assertOk()
            ->assertJsonPath('data.calendarEntry', null);
        $this->graphqlRequest($token, '{ calendarEntry(id: "ungueltig") { title } }')
            ->assertOk()
            ->assertJsonPath('data.calendarEntry', null);

        // Rechteentzug wirkt beim nächsten Request sofort.
        $user->cities()->detach($cityA->id);
        $afterRevocation = $this->graphqlRequest($token, '
            query {
              calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") {
                nodes { title }
              }
            }
        ')->assertOk();
        self::assertNotContains('Intern A', $this->nodeTitles($afterRevocation->json('data.calendarEntries.nodes')));
        self::assertContains('Privat eigen', $this->nodeTitles($afterRevocation->json('data.calendarEntries.nodes')));
    }

    public function test_cursor_pagination_range_limits_and_time_semantics(): void
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id]);
        $token = $this->graphqlPersonalToken($user, [GraphqlScope::CALENDARS_READ]);
        $this->calendarEntry([$city->id], CalendarEntryVisibility::PUBLIC, [
            'title' => 'Erster',
            'starts_at' => CarbonImmutable::parse('2026-06-14 08:30:00', 'Europe/Berlin')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-06-14 09:30:00', 'Europe/Berlin')->utc(),
        ]);
        $this->calendarEntry([$city->id], CalendarEntryVisibility::PUBLIC, [
            'title' => 'Zweiter',
            'starts_at' => CarbonImmutable::parse('2026-06-14 10:00:00', 'Europe/Berlin')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-06-14 11:00:00', 'Europe/Berlin')->utc(),
        ]);
        $this->calendarEntry([$city->id], CalendarEntryVisibility::PUBLIC, [
            'title' => 'Dritter',
            'starts_at' => CarbonImmutable::parse('2026-06-14 12:00:00', 'Europe/Berlin')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-06-14 13:00:00', 'Europe/Berlin')->utc(),
        ]);

        $page1 = $this->graphqlRequest($token, '
            query {
              calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z", first: 2) {
                nodes { id uid title startsAt }
                pageInfo { hasNextPage endCursor }
              }
            }
        ')->assertOk();
        self::assertSame(['Erster', 'Zweiter'], $this->nodeTitles($page1->json('data.calendarEntries.nodes')));
        self::assertTrue($page1->json('data.calendarEntries.pageInfo.hasNextPage'));
        self::assertSame('2026-06-14T06:30:00Z', $page1->json('data.calendarEntries.nodes.0.startsAt'));
        $cursor = $page1->json('data.calendarEntries.pageInfo.endCursor');
        self::assertIsString($cursor);

        $page2 = $this->graphqlRequest($token, '
            query($after: String) {
              calendarEntries(
                from: "2026-06-01T00:00:00Z",
                to: "2026-06-30T23:59:59Z",
                first: 2,
                after: $after
              ) {
                nodes { title }
                pageInfo { hasNextPage endCursor }
              }
            }
        ', ['after' => $cursor])->assertOk();
        self::assertSame(['Dritter'], $this->nodeTitles($page2->json('data.calendarEntries.nodes')));
        self::assertFalse($page2->json('data.calendarEntries.pageInfo.hasNextPage'));

        $this->graphqlRequest($token, '
            { calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z", first: 101) { nodes { id } } }
        ')->assertOk()->assertJsonPath('errors.0.extensions.code', 'INVALID_ARGUMENT');
        $this->graphqlRequest($token, '
            { calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z", after: "kaputt") { nodes { id } } }
        ')->assertOk()->assertJsonPath('errors.0.extensions.code', 'INVALID_ARGUMENT');
        $this->graphqlRequest($token, '
            { calendarEntries(from: "2026-01-01T00:00:00Z", to: "2027-06-01T00:00:00Z") { nodes { id } } }
        ')->assertOk()->assertJsonPath('errors.0.extensions.code', 'INVALID_ARGUMENT');
    }

    public function test_services_places_organizations_and_person_fields_are_explicitly_scoped(): void
    {
        $city = City::factory()->createOne();
        $organization = Organization::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'parish',
            'name' => 'Gemeindeorganisation',
            'legacy_city_id' => $city->id,
        ]);
        $location = Location::factory()->createOne(['city_id' => $city->id, 'name' => 'Stadtkirche']);
        $tag = Tag::factory()->createOne(['name' => 'Musik']);
        $user = $this->graphqlUser([$city->id]);
        $participant = $this->graphqlUser([$city->id], [
            'first_name' => 'Anna',
            'last_name' => 'Beispiel',
            'email' => 'geheim@example.test',
        ]);
        $service = $this->graphqlService($city, $location, [$participant], [$tag], null, 'Sonntagsgottesdienst');
        $token = $this->graphqlPersonalToken($user, [
            GraphqlScope::SERVICES_READ,
            GraphqlScope::PLACES_READ,
            GraphqlScope::ORGANIZATIONS_READ,
        ]);

        $response = $this->graphqlRequest($token, '
            query {
              services(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") {
                nodes {
                  id
                  title
                  description
                  date
                  time
                  allDay
                  place { id name cityName }
                  organization { id name type }
                  participants { person { id displayName } role }
                  tags { id name }
                }
              }
            }
        ')->assertOk();
        $node = $response->json('data.services.nodes.0');
        self::assertIsArray($node);
        self::assertSame('Sonntagsgottesdienst', $node['title']);
        self::assertSame('2026-06-14', $node['date']);
        self::assertSame('08:30', $node['time']);
        $place = $node['place'] ?? null;
        self::assertIsArray($place);
        self::assertSame('Stadtkirche', $place['name'] ?? null);
        $organization = $node['organization'] ?? null;
        self::assertIsArray($organization);
        self::assertSame('Gemeindeorganisation', $organization['name'] ?? null);
        $participants = $node['participants'] ?? null;
        self::assertIsArray($participants);
        $firstParticipant = $participants[0] ?? null;
        self::assertIsArray($firstParticipant);
        $person = $firstParticipant['person'] ?? null;
        self::assertIsArray($person);
        self::assertSame('Anna Beispiel', $person['displayName'] ?? null);
        $tags = $node['tags'] ?? null;
        self::assertIsArray($tags);
        $firstTag = $tags[0] ?? null;
        self::assertIsArray($firstTag);
        self::assertSame('Musik', $firstTag['name'] ?? null);
        self::assertStringNotContainsString('geheim@example.test', (string) $response->getContent());
        $serviceNodeId = $node['id'] ?? null;
        self::assertIsString($serviceNodeId);
        self::assertNotSame($this->keyString($service->getKey()), $serviceNodeId);

        $direct = $this->graphqlRequest(
            $token,
            'query($id: ID!) { service(id: $id) { id title } }',
            ['id' => $serviceNodeId],
        )->assertOk();
        self::assertSame('Sonntagsgottesdienst', $direct->json('data.service.title'));

        $this->graphqlRequest($token, '{ places { nodes { id name cityName } } }')
            ->assertOk()
            ->assertJsonPath('data.places.nodes.0.name', 'Stadtkirche');
        $this->graphqlRequest($token, '{ organizations { nodes { id name type } } }')
            ->assertOk()
            ->assertJsonPath('data.organizations.nodes.0.name', 'Gemeindeorganisation');

        // Fremder Ort und fremde Organisation bleiben auch per Direktzugriff unsichtbar.
        $foreignCity = City::factory()->createOne();
        $foreignPlace = Location::factory()->createOne(['city_id' => $foreignCity->id, 'name' => 'Fremdort']);
        $foreignOrg = Organization::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'parish',
            'name' => 'Fremdorganisation',
            'legacy_city_id' => $foreignCity->id,
        ]);
        $placeId = GraphqlIdCodec::encode('place', $foreignPlace->id);
        $orgId = GraphqlIdCodec::encode('organization', $foreignOrg->uuid);
        $this->graphqlRequest($token, 'query($id: ID!) { place(id: $id) { id } }', ['id' => $placeId])
            ->assertOk()->assertJsonPath('data.place', null);
        $this->graphqlRequest($token, 'query($id: ID!) { organization(id: $id) { id } }', ['id' => $orgId])
            ->assertOk()->assertJsonPath('data.organization', null);
    }

    public function test_viewer_organization_and_participants_respect_scopes_and_visible_cities(): void
    {
        $cityA = City::factory()->createOne();
        $cityB = City::factory()->createOne();
        $admin = $this->graphqlUser([$cityA->id]);
        $admin->cities()->syncWithoutDetaching([$cityA->id => ['permission' => 'a']]);
        $organization = Organization::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'parish',
            'name' => 'Organisation Sichtbarkeit',
            'legacy_city_id' => $cityA->id,
        ]);
        $location = Location::factory()->createOne(['city_id' => $cityA->id, 'name' => 'Ort']);
        $visibleParticipant = $this->graphqlUser([$cityA->id], [
            'first_name' => 'Sichtbar',
            'last_name' => 'Person',
        ]);
        $foreignParticipant = $this->graphqlUser([$cityB->id], [
            'first_name' => 'Fremd',
            'last_name' => 'Person',
        ]);
        $this->graphqlService(
            $cityA,
            $location,
            [$visibleParticipant, $foreignParticipant],
            [],
            null,
            'Sichtbarkeitsgottesdienst',
        );

        $withoutOrgScope = $this->graphqlServiceAccountToken($admin, $organization, [
            GraphqlScope::CALENDARS_READ,
            GraphqlScope::SERVICES_READ,
        ]);
        $response = $this->graphqlRequest($withoutOrgScope, '
            query {
              viewer { organization { id name } }
              calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") {
                nodes { participants { person { id displayName } } }
              }
              services(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") {
                nodes { participants { person { id displayName } } }
              }
            }
        ')->assertOk();
        self::assertNull($response->json('data.viewer.organization'));
        $content = (string) $response->getContent();
        self::assertStringContainsString('Sichtbar Person', $content);
        self::assertStringNotContainsString('Fremd Person', $content);

        $withOrgScope = $this->graphqlServiceAccountToken($admin, $organization, [
            GraphqlScope::ORGANIZATIONS_READ,
        ]);
        $this->graphqlRequest($withOrgScope, '{ viewer { organization { id name } } }')
            ->assertOk()
            ->assertJsonPath('data.viewer.organization.name', 'Organisation Sichtbarkeit');
    }

    public function test_services_query_is_database_paginated_and_query_count_is_constant(): void
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id]);
        $location = Location::factory()->createOne(['city_id' => $city->id, 'name' => 'Kirche']);
        $tag = Tag::factory()->createOne(['name' => 'Gottesdienst']);
        $participant = $this->graphqlUser([$city->id], ['first_name' => 'Anna', 'last_name' => 'Beispiel']);
        $token = $this->graphqlPersonalToken($user, [
            GraphqlScope::SERVICES_READ,
            GraphqlScope::PLACES_READ,
        ]);
        $query = '
            query {
              services(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z", first: 2) {
                nodes {
                  id
                  place { name cityName }
                  participants { person { id displayName } role }
                  tags { name }
                }
                pageInfo { hasNextPage endCursor }
              }
            }
        ';
        for ($index = 0; $index < 2; $index++) {
            $this->graphqlService(
                $city,
                $location,
                [$participant],
                [$tag],
                CarbonImmutable::parse('2026-06-14 08:30:00', 'Europe/Berlin')->addDays($index),
                'Gottesdienst '.$index,
            );
        }
        $firstQueries = $this->selectQueries($token, $query);
        $firstCount = count($firstQueries);
        self::assertTrue(
            array_filter(
                $firstQueries,
                static fn (string $sql): bool => str_contains(strtolower($sql), 'calendar_entries')
                    && preg_match('/\blimit\s+\d+/i', $sql) === 1,
            ) !== [],
            'Die Datenbankabfrage muss limit/offset enthalten.',
        );
        self::assertSame(
            [],
            array_filter($firstQueries, static fn (string $sql): bool => str_contains(strtolower($sql), 'from "funerals"')),
            'Die GraphQL-Abfrage darf keine ungenutzten Standardrelationen laden.',
        );

        for ($index = 2; $index < 6; $index++) {
            $this->graphqlService(
                $city,
                $location,
                [$participant],
                [$tag],
                CarbonImmutable::parse('2026-06-14 08:30:00', 'Europe/Berlin')->addDays($index),
                'Gottesdienst '.$index,
            );
        }
        $secondCount = count($this->selectQueries($token, $query));
        self::assertGreaterThan(0, $firstCount);
        self::assertSame($firstCount, $secondCount);
    }

    public function test_service_account_and_private_access_do_not_issue_n_plus_one_queries(): void
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id]);
        $token = $this->graphqlPersonalToken($user, [GraphqlScope::CALENDARS_READ]);
        $query = '
            query {
              calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") {
                nodes { title participants { person { displayName } } }
              }
            }
        ';
        for ($index = 0; $index < 2; $index++) {
            $entry = $this->calendarEntry([$city->id], CalendarEntryVisibility::PRIVATE, ['title' => 'Privat '.$index]);
            $entry->users()->attach($user->id, ['role' => 'participant']);
            $entry->users()->attach($this->graphqlUser([$city->id])->id, ['role' => 'participant']);
        }
        $firstPrivateCount = count($this->selectQueries($token, $query));
        for ($index = 2; $index < 6; $index++) {
            $entry = $this->calendarEntry([$city->id], CalendarEntryVisibility::PRIVATE, ['title' => 'Privat '.$index]);
            $entry->users()->attach($user->id, ['role' => 'participant']);
            $entry->users()->attach($this->graphqlUser([$city->id])->id, ['role' => 'participant']);
        }
        $secondPrivateCount = count($this->selectQueries($token, $query));
        self::assertGreaterThan(0, $firstPrivateCount);
        self::assertSame($firstPrivateCount, $secondPrivateCount);

        $admin = $this->graphqlUser([$city->id]);
        $admin->cities()->syncWithoutDetaching([$city->id => ['permission' => 'a']]);
        $organization = Organization::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'parish',
            'name' => 'Organisation N+1',
            'legacy_city_id' => $city->id,
        ]);
        $serviceToken = $this->graphqlServiceAccountToken($admin, $organization, [
            GraphqlScope::CALENDARS_READ,
            GraphqlScope::SERVICES_READ,
        ]);
        $serviceQuery = '
            query {
              calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") {
                nodes { title participants { person { displayName } } }
              }
              services(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") {
                nodes { title participants { person { displayName } } }
              }
            }
        ';
        $serviceLocation = Location::factory()->createOne(['city_id' => $city->id, 'name' => 'Dienstort']);
        for ($index = 0; $index < 2; $index++) {
            $this->calendarEntry([$city->id], CalendarEntryVisibility::PUBLIC, ['title' => 'Öffentlich '.$index]);
            $this->graphqlService($city, $serviceLocation, [$this->graphqlUser([$city->id])], [], CarbonImmutable::parse('2026-06-14 10:00:00', 'Europe/Berlin')->addDays($index), 'Dienst '.$index);
        }
        $firstServiceCount = count($this->selectQueries($serviceToken, $serviceQuery));
        for ($index = 2; $index < 6; $index++) {
            $this->calendarEntry([$city->id], CalendarEntryVisibility::PUBLIC, ['title' => 'Öffentlich '.$index]);
            $this->graphqlService($city, $serviceLocation, [$this->graphqlUser([$city->id])], [], CarbonImmutable::parse('2026-06-14 10:00:00', 'Europe/Berlin')->addDays($index), 'Dienst '.$index);
        }
        $secondServiceCount = count($this->selectQueries($serviceToken, $serviceQuery));
        self::assertGreaterThan(0, $firstServiceCount);
        self::assertSame($firstServiceCount, $secondServiceCount);
    }

    /**
     * Führt eine GraphQL-Abfrage aus und liefert die ausgeführten SELECT-Statements.
     *
     * @return list<string>
     */
    private function selectQueries(string $token, string $query): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->graphqlRequest($token, $query)->assertOk();
        $entries = DB::getQueryLog();
        DB::disableQueryLog();
        DB::flushQueryLog();
        $result = [];
        foreach ($entries as $entry) {
            $sql = is_array($entry) && is_string($entry['query'] ?? null)
                ? strtolower(ltrim($entry['query']))
                : '';
            if (str_starts_with($sql, 'select')) {
                $result[] = $sql;
            }
        }

        return $result;
    }

    public function test_reference_queries_do_not_issue_domain_write_statements(): void
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id]);
        $this->calendarEntry([$city->id], CalendarEntryVisibility::PUBLIC, ['title' => 'Lesezeichen']);
        $token = $this->graphqlPersonalToken($user, [
            GraphqlScope::CALENDARS_READ,
            GraphqlScope::SERVICES_READ,
            GraphqlScope::PLACES_READ,
            GraphqlScope::ORGANIZATIONS_READ,
            GraphqlScope::DOCUMENTS_READ,
        ]);
        $writes = [];
        DB::listen(static function (QueryExecuted $query) use (&$writes): void {
            $sql = strtolower(ltrim($query->sql));
            if (preg_match('/^(insert|update|delete|replace)/', $sql) === 1) {
                $writes[] = $sql;
            }
        });

        $this->graphqlRequest($token, '
            query {
              apiVersion
              viewer { subjectType scopes }
              calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") { nodes { id title } }
              services(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") { nodes { id } }
              places { nodes { id } }
              organizations { nodes { id } }
            }
        ')->assertOk();

        self::assertSame([], $writes, 'Leseabfragen dürfen keine fachlichen Schreiboperationen auslösen.');
    }

    public function test_query_count_remains_constant_for_nested_calendar_entries(): void
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id]);
        $token = $this->graphqlPersonalToken($user, [
            GraphqlScope::CALENDARS_READ,
            GraphqlScope::PLACES_READ,
            GraphqlScope::ORGANIZATIONS_READ,
        ]);
        $location = Location::factory()->createOne(['city_id' => $city->id, 'name' => 'Ort']);
        $tag = Tag::factory()->createOne(['name' => 'Tag']);
        Organization::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'parish',
            'name' => 'Organisation',
            'legacy_city_id' => $city->id,
        ]);
        for ($index = 0; $index < 2; $index++) {
            $entry = $this->calendarEntry([$city->id], CalendarEntryVisibility::PUBLIC, ['title' => 'E'.$index]);
            $entry->locations()->sync([$location->id]);
            $entry->tags()->sync([$tag->id]);
            $entry->users()->attach($user->id, ['role' => 'participant']);
        }
        $query = '
            query {
              calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") {
                nodes {
                  title
                  participants { person { id displayName } role }
                  places { id name cityName }
                  organizations { id name }
                  tags { id name }
                }
              }
            }
        ';
        $countSelects = function () use ($token, $query): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->graphqlRequest($token, $query)->assertOk();
            $selects = 0;
            foreach (DB::getQueryLog() as $entry) {
                $sql = is_array($entry) && is_string($entry['query'] ?? null)
                    ? strtolower(ltrim($entry['query']))
                    : '';
                if (str_starts_with($sql, 'select')) {
                    $selects++;
                }
            }
            DB::disableQueryLog();
            DB::flushQueryLog();

            return $selects;
        };
        $first = $countSelects();
        for ($index = 2; $index < 6; $index++) {
            $entry = $this->calendarEntry([$city->id], CalendarEntryVisibility::PUBLIC, ['title' => 'E'.$index]);
            $entry->locations()->sync([$location->id]);
            $entry->tags()->sync([$tag->id]);
            $entry->users()->attach($user->id, ['role' => 'participant']);
        }
        $second = $countSelects();
        self::assertGreaterThan(0, $first);
        self::assertSame($first, $second, 'Nested Kalenderabfragen dürfen nicht mit der Eintragsanzahl wachsen.');
    }

    public function test_sequential_requests_with_different_tokens_do_not_leak_data_under_octane_like_reuse(): void
    {
        $city = City::factory()->createOne();
        $userA = $this->graphqlUser([$city->id]);
        $userB = $this->graphqlUser([$city->id]);
        $entryA = $this->calendarEntry([$city->id], CalendarEntryVisibility::PRIVATE, ['title' => 'Geheim A']);
        $entryA->users()->attach($userA->id, ['role' => 'participant']);
        $entryB = $this->calendarEntry([$city->id], CalendarEntryVisibility::PRIVATE, ['title' => 'Geheim B']);
        $entryB->users()->attach($userB->id, ['role' => 'participant']);
        $tokenA = $this->graphqlPersonalToken($userA, [GraphqlScope::CALENDARS_READ]);
        $tokenB = $this->graphqlPersonalToken($userB, [GraphqlScope::CALENDARS_READ]);
        $query = '
            query {
              calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z") {
                nodes { title }
              }
            }
        ';
        $first = $this->graphqlRequest($tokenA, $query)->assertOk();
        $firstTitles = $this->nodeTitles($first->json('data.calendarEntries.nodes'));
        self::assertContains('Geheim A', $firstTitles);
        self::assertNotContains('Geheim B', $firstTitles);

        $second = $this->graphqlRequest($tokenB, $query)->assertOk();
        $secondTitles = $this->nodeTitles($second->json('data.calendarEntries.nodes'));
        self::assertContains('Geheim B', $secondTitles);
        self::assertNotContains('Geheim A', $secondTitles);
    }

    public function test_filters_cannot_expand_visibility_and_require_nested_scopes(): void
    {
        $cityA = City::factory()->createOne();
        $cityB = City::factory()->createOne();
        $user = $this->graphqlUser([$cityA->id]);
        $foreignUser = $this->graphqlUser([$cityB->id]);
        $ownPlace = Location::factory()->createOne(['city_id' => $cityA->id, 'name' => 'Eigener Ort']);
        $foreignPlace = Location::factory()->createOne(['city_id' => $cityB->id, 'name' => 'Fremder Ort']);
        $ownOrganization = Organization::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'parish',
            'name' => 'Eigene Organisation',
            'legacy_city_id' => $cityA->id,
        ]);
        $foreignOrganization = Organization::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'parish',
            'name' => 'Fremde Organisation',
            'legacy_city_id' => $cityB->id,
        ]);
        $ownTag = Tag::factory()->createOne(['name' => 'Eigenes Tag']);
        $foreignTag = Tag::factory()->createOne(['name' => 'Fremdes Tag']);

        $entry = $this->calendarEntry([$cityA->id], CalendarEntryVisibility::PUBLIC, ['title' => 'Eigener Eintrag']);
        $entry->locations()->sync([$ownPlace->id]);
        $entry->tags()->sync([$ownTag->id]);
        $entry->users()->attach($user->id, ['role' => 'participant']);
        $this->graphqlService($cityA, $ownPlace, [$user], [$ownTag], null, 'Eigener Gottesdienst');

        $personId = GraphqlIdCodec::encode('person', $user->id);
        $foreignPersonId = GraphqlIdCodec::encode('person', $foreignUser->id);
        $ownPlaceId = GraphqlIdCodec::encode('place', $ownPlace->id);
        $foreignPlaceId = GraphqlIdCodec::encode('place', $foreignPlace->id);
        $ownOrgId = GraphqlIdCodec::encode('organization', $ownOrganization->uuid);
        $foreignOrgId = GraphqlIdCodec::encode('organization', $foreignOrganization->uuid);
        $ownTagId = GraphqlIdCodec::encode('tag', $ownTag->id);
        $foreignTagId = GraphqlIdCodec::encode('tag', $foreignTag->id);

        $calendarToken = $this->graphqlPersonalToken($user, [GraphqlScope::CALENDARS_READ]);
        $calendarAndPlaces = $this->graphqlPersonalToken($user, [
            GraphqlScope::CALENDARS_READ,
            GraphqlScope::PLACES_READ,
        ]);
        $calendarAll = $this->graphqlPersonalToken($user, [
            GraphqlScope::CALENDARS_READ,
            GraphqlScope::PLACES_READ,
            GraphqlScope::ORGANIZATIONS_READ,
        ]);
        $calendarQuery = static function (string $filter): string {
            return 'query { calendarEntries(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z", filter: { '.$filter.' }) { nodes { title } } }';
        };

        $ownPerson = $this->graphqlRequest($calendarToken, $calendarQuery('personIds: ["'.$personId.'"]'))->assertOk();
        self::assertContains('Eigener Eintrag', $this->nodeTitles($ownPerson->json('data.calendarEntries.nodes')));
        $foreignPerson = $this->graphqlRequest($calendarToken, $calendarQuery('personIds: ["'.$foreignPersonId.'"]'))->assertOk();
        self::assertSame([], $foreignPerson->json('data.calendarEntries.nodes'));

        $this->graphqlRequest($calendarToken, $calendarQuery('placeIds: ["'.$ownPlaceId.'"]'))
            ->assertOk()->assertJsonPath('errors.0.extensions.code', 'FORBIDDEN');
        $foreignPlaceResult = $this->graphqlRequest($calendarAndPlaces, $calendarQuery('placeIds: ["'.$foreignPlaceId.'"]'))->assertOk();
        self::assertSame([], $foreignPlaceResult->json('data.calendarEntries.nodes'));
        $ownPlaceResult = $this->graphqlRequest($calendarAndPlaces, $calendarQuery('placeIds: ["'.$ownPlaceId.'"]'))->assertOk();
        self::assertContains('Eigener Eintrag', $this->nodeTitles($ownPlaceResult->json('data.calendarEntries.nodes')));

        $this->graphqlRequest($calendarAndPlaces, $calendarQuery('organizationIds: ["'.$ownOrgId.'"]'))
            ->assertOk()->assertJsonPath('errors.0.extensions.code', 'FORBIDDEN');
        $foreignOrg = $this->graphqlRequest($calendarAll, $calendarQuery('organizationIds: ["'.$foreignOrgId.'"]'))->assertOk();
        self::assertSame([], $foreignOrg->json('data.calendarEntries.nodes'));
        $ownOrg = $this->graphqlRequest($calendarAll, $calendarQuery('organizationIds: ["'.$ownOrgId.'"]'))->assertOk();
        self::assertContains('Eigener Eintrag', $this->nodeTitles($ownOrg->json('data.calendarEntries.nodes')));

        $ownTagResult = $this->graphqlRequest($calendarToken, $calendarQuery('tagIds: ["'.$ownTagId.'"]'))->assertOk();
        self::assertContains('Eigener Eintrag', $this->nodeTitles($ownTagResult->json('data.calendarEntries.nodes')));
        $foreignTagResult = $this->graphqlRequest($calendarToken, $calendarQuery('tagIds: ["'.$foreignTagId.'"]'))->assertOk();
        self::assertSame([], $foreignTagResult->json('data.calendarEntries.nodes'));

        $serviceToken = $this->graphqlPersonalToken($user, [
            GraphqlScope::SERVICES_READ,
            GraphqlScope::PLACES_READ,
            GraphqlScope::ORGANIZATIONS_READ,
        ]);
        $serviceQuery = static function (string $filter): string {
            return 'query { services(from: "2026-06-01T00:00:00Z", to: "2026-06-30T23:59:59Z", filter: { '.$filter.' }) { nodes { title } } }';
        };
        $serviceOwnPerson = $this->graphqlRequest($serviceToken, $serviceQuery('personIds: ["'.$personId.'"]'))->assertOk();
        self::assertSame(['Eigener Gottesdienst'], $this->nodeTitles($serviceOwnPerson->json('data.services.nodes')));
        $serviceForeignPerson = $this->graphqlRequest($serviceToken, $serviceQuery('personIds: ["'.$foreignPersonId.'"]'))->assertOk();
        self::assertSame([], $serviceForeignPerson->json('data.services.nodes'));
        $serviceForeignPlace = $this->graphqlRequest($serviceToken, $serviceQuery('placeIds: ["'.$foreignPlaceId.'"]'))->assertOk();
        self::assertSame([], $serviceForeignPlace->json('data.services.nodes'));
        $serviceForeignOrg = $this->graphqlRequest($serviceToken, $serviceQuery('organizationIds: ["'.$foreignOrgId.'"]'))->assertOk();
        self::assertSame([], $serviceForeignOrg->json('data.services.nodes'));
        $serviceForeignTag = $this->graphqlRequest($serviceToken, $serviceQuery('tagIds: ["'.$foreignTagId.'"]'))->assertOk();
        self::assertSame([], $serviceForeignTag->json('data.services.nodes'));
    }

    public function test_direct_service_and_repeated_reference_queries_reuse_request_cache(): void
    {
        $city = City::factory()->createOne();
        $user = $this->graphqlUser([$city->id]);
        $location = Location::factory()->createOne(['city_id' => $city->id, 'name' => 'Kirche']);
        $tag = Tag::factory()->createOne(['name' => 'Musik']);
        $participant = $this->graphqlUser([$city->id], ['first_name' => 'Anna', 'last_name' => 'Beispiel']);
        $service = $this->graphqlService($city, $location, [$participant], [$tag], null, 'Direktgottesdienst');
        $serviceId = GraphqlIdCodec::encode('service', $this->keyString($service->getKey()));
        $token = $this->graphqlPersonalToken($user, [
            GraphqlScope::CALENDARS_READ,
            GraphqlScope::SERVICES_READ,
            GraphqlScope::PLACES_READ,
            GraphqlScope::ORGANIZATIONS_READ,
        ]);
        $query = 'query {'
            .' first: service(id: "'.$serviceId.'") { id title place { name cityName } participants { person { id displayName } } tags { name } }'
            .' second: service(id: "'.$serviceId.'") { id participants { person { id displayName } } }'
            .'}';
        $firstCount = count($this->selectQueries($token, $query));
        for ($index = 0; $index < 5; $index++) {
            $extraParticipant = $this->graphqlUser([$city->id], ['first_name' => 'Extra'.$index, 'last_name' => 'Person']);
            $service->participants()->attach($extraParticipant->id, ['category' => 'P']);
        }
        $secondCount = count($this->selectQueries($token, $query));
        self::assertGreaterThan(0, $firstCount);
        self::assertSame($firstCount, $secondCount, 'service(id) darf für zusätzliche Mitwirkende keine N+1-Abfragen auslösen.');

        $placeQueries = $this->selectQueries($token, '{ a: places(first: 5) { nodes { id } } b: places(first: 5) { nodes { id } } }');
        $cityUserQueries = array_values(array_filter(
            $placeQueries,
            static fn (string $sql): bool => str_contains($sql, 'city_user'),
        ));
        self::assertCount(1, $cityUserQueries, 'Wiederholte Root-Aliase müssen den gecachten Geltungsbereich verwenden.');
    }

    /**
     * Liest Titel aus einer GraphQL-Knotenliste.
     *
     * @param  mixed  $nodes  GraphQL-Knotenliste.
     * @return list<string>
     */
    private function nodeTitles(mixed $nodes): array
    {
        if (! is_array($nodes)) {
            return [];
        }
        $titles = [];
        foreach ($nodes as $node) {
            if (is_array($node) && is_string($node['title'] ?? null)) {
                $titles[] = $node['title'];
            }
        }

        return $titles;
    }
}
