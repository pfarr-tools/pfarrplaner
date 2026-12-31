<?php

namespace Tests\Feature;

use App\DAV\DAVCalendarItem;
use App\Http\Controllers\DAV\Support\SabreHttpBridge;
use App\Http\Middleware\Support\LegacyApiTokenRotation;
use App\Models\Calendar\External\CalendarConnection;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Rites\Baptism;
use App\Models\Service;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Sabre\HTTP\Response as SabreResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Tests\TestCase;

/** Verify CalDAV HTTP integration, access control, and DAV protocol errors. */
final class CalDavHttpFeatureTest extends TestCase
{
    /** Discovery and collection PROPFIND requests return DAV XML without leaking HTTP errors. */
    public function test_propfind_discovery_and_calendar_collection_return_dav_xml(): void
    {
        [$user, $token, $connection, $service] = $this->calendarFixture();
        $calendarPath = $this->calendarPath($connection);

        $root = $this->davRequest('PROPFIND', '/dav/', $user, $token, '', ['Depth' => '0']);
        $root->assertStatus(207)
            ->assertHeader('Content-Type', 'application/xml; charset=utf-8');
        self::assertStringContainsString('/dav/', (string) $root->getContent());
        $this->assertNoDavError($root);
        self::assertSame([], $root->headers->getCookies());

        $email = $this->userEmail($user);
        $principal = $this->davRequest(
            'PROPFIND',
            '/dav/principals/'.$email.'/',
            $user,
            $token,
            '',
            ['Depth' => '0']
        );
        $principal->assertStatus(207);
        $this->assertNoDavError($principal);
        self::assertStringContainsString('principals/'.$email.'/', (string) $principal->getContent());

        $home = $this->davRequest('PROPFIND', '/dav/calendars/'.$email.'/', $user, $token, '', ['Depth' => '1']);
        $home->assertStatus(207);
        $this->assertNoDavError($home);
        self::assertStringContainsString($calendarPath, (string) $home->getContent());

        foreach (['0', '1'] as $depth) {
            $calendar = $this->davRequest('PROPFIND', $calendarPath, $user, $token, '', ['Depth' => $depth]);
            $calendar->assertStatus(207);
            $this->assertNoDavError($calendar);
            self::assertStringContainsString($calendarPath, (string) $calendar->getContent());
            if ($depth === '1') {
                $object = $service->getCalendarItem('')->toCalendarObject();
                self::assertStringContainsString($this->objectUri($object), (string) $calendar->getContent());
            }
        }
    }

    /** Sync reports, single GET, OPTIONS, and well-known discovery work over Laravel HTTP. */
    public function test_sync_reports_get_and_options_return_expected_resources(): void
    {
        [$user, $token, $connection, $service] = $this->calendarFixture();
        $calendarPath = $this->calendarPath($connection);
        $object = $service->getCalendarItem('')->toCalendarObject();
        $objectUri = $this->objectUri($object);
        $objectPath = $calendarPath.$objectUri;

        $options = $this->davRequest('OPTIONS', '/dav/', $user, $token);
        $options->assertOk();
        self::assertStringContainsString('PROPFIND', (string) $options->headers->get('Allow'));
        self::assertStringContainsString('REPORT', (string) $options->headers->get('Allow'));
        self::assertNotNull($options->headers->get('DAV'));

        $get = $this->davRequest('GET', $objectPath, $user, $token);
        $get->assertOk();
        self::assertStringStartsWith('text/calendar', (string) $get->headers->get('Content-Type'));
        $content = (string) $get->getContent();
        self::assertStringContainsString('BEGIN:VCALENDAR', $content);
        self::assertStringContainsString('BEGIN:VEVENT', $content);
        $serviceId = $service->getKey();
        self::assertIsInt($serviceId);
        self::assertStringContainsString('UID:App-Models-Service--'.$serviceId.'@', $content);

        $queryBody = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">
  <d:prop><d:getetag/><c:calendar-data/></d:prop>
  <c:filter><c:comp-filter name="VCALENDAR"/></c:filter>
</c:calendar-query>
XML;
        $query = $this->davRequest('REPORT', $calendarPath, $user, $token, $queryBody, [
            'Depth' => '1',
            'Content-Type' => 'application/xml; charset=utf-8',
        ]);
        $query->assertStatus(207);
        $this->assertNoDavError($query);
        self::assertStringContainsString($objectUri, (string) $query->getContent());

        $multigetBody = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<c:calendar-multiget xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">
  <d:prop><d:getetag/><c:calendar-data/></d:prop>
  <d:href>{$objectPath}</d:href>
</c:calendar-multiget>
XML;
        $multiget = $this->davRequest('REPORT', $calendarPath, $user, $token, $multigetBody, [
            'Depth' => '1',
            'Content-Type' => 'application/xml; charset=utf-8',
        ]);
        $multiget->assertStatus(207);
        $this->assertNoDavError($multiget);
        self::assertStringContainsString($objectUri, (string) $multiget->getContent());
        self::assertStringContainsString('BEGIN:VCALENDAR', (string) $multiget->getContent());

        $syncBody = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<d:sync-collection xmlns:d="DAV:">
  <d:sync-token/>
  <d:sync-level>1</d:sync-level>
  <d:prop><d:getetag/></d:prop>
</d:sync-collection>
XML;
        $sync = $this->davRequest('REPORT', $calendarPath, $user, $token, $syncBody, [
            'Depth' => '1',
            'Content-Type' => 'application/xml; charset=utf-8',
        ]);
        $sync->assertStatus(207);
        $this->assertNoDavError($sync, false);
        self::assertStringContainsString('sync-token', (string) $sync->getContent());

        $discovery = $this->flushHeaders()->get('/.well-known/caldav');
        $discovery->assertRedirect('/dav/');
        self::assertSame([], $discovery->headers->getCookies());
    }

    /** The HTTP bridge preserves multiple header values and the response body. */
    public function test_http_bridge_preserves_multiple_header_values(): void
    {
        $sabreResponse = new SabreResponse(207, ['Content-Type' => ['application/xml', 'charset=utf-8']]);
        $sabreResponse->setBody('body');
        $sabreResponse->addHeader('WWW-Authenticate', ['Basic realm="a"', 'Bearer realm="b"']);

        $response = SabreHttpBridge::toLaravelResponse($sabreResponse);

        self::assertSame(207, $response->getStatusCode());
        self::assertSame('body', $response->getContent());
        self::assertSame(['application/xml', 'charset=utf-8'], $response->headers->all('content-type'));
        self::assertSame(
            ['Basic realm="a"', 'Bearer realm="b"'],
            $response->headers->all('www-authenticate')
        );
    }

    /** Invalid tokens, foreign calendars, and foreign objects are rejected safely. */
    public function test_authentication_and_calendar_access_errors_are_safe(): void
    {
        [$owner, $ownerToken, $ownerConnection] = $this->calendarFixture('owner@example.test', 'Eigener Kalender');
        [$other, $otherToken, $otherConnection, $otherService] = $this->calendarFixture('other@example.test', 'Fremder Kalender');
        $ownerPath = $this->calendarPath($ownerConnection);
        $otherPath = $this->calendarPath($otherConnection);

        $anonymous = $this->davRequest('PROPFIND', '/dav/', null, null, '', ['Depth' => '0']);
        $anonymous->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Basic realm="Pfarrplaner DAV"');
        self::assertNull($anonymous->headers->get('Location'));

        $wrongToken = $this->davRequest('PROPFIND', '/dav/', $owner, 'wrong-token', '', ['Depth' => '0']);
        $wrongToken->assertUnauthorized();
        self::assertStringContainsString('Pfarrplaner DAV', (string) $wrongToken->headers->get('WWW-Authenticate'));

        $foreignCalendar = $this->davRequest('PROPFIND', $ownerPath, $other, $otherToken, '', ['Depth' => '0']);
        self::assertContains($foreignCalendar->getStatusCode(), [403, 404]);
        self::assertStringNotContainsString('Eigener Kalender', (string) $foreignCalendar->getContent());
        self::assertStringNotContainsString('App-Models-Service', (string) $foreignCalendar->getContent());

        $foreignObject = $this->davRequest(
            'GET',
            $otherPath.$this->objectUriFor($ownerConnection),
            $other,
            $otherToken
        );
        $foreignObject->assertNotFound();
        self::assertStringNotContainsString('BEGIN:VCALENDAR', (string) $foreignObject->getContent());

        $unknown = $this->davRequest(
            'PROPFIND',
            '/dav/calendars/'.$this->userEmail($owner).'/unbekannt/',
            $owner,
            $ownerToken,
            '',
            ['Depth' => '0']
        );
        $unknown->assertNotFound();
        self::assertStringContainsString('application/xml', (string) $unknown->headers->get('Content-Type'));

        $invalidXml = $this->davRequest(
            'PROPFIND',
            $ownerPath,
            $owner,
            $ownerToken,
            '<d:propfind xmlns:d="DAV:"><broken>',
            ['Depth' => '0', 'Content-Type' => 'application/xml; charset=utf-8']
        );
        $invalidXml->assertStatus(400);
        self::assertStringContainsString('application/xml', (string) $invalidXml->headers->get('Content-Type'));
        self::assertStringContainsString('<d:error', (string) $invalidXml->getContent());

        self::assertStringNotContainsString($otherService->titleTextWithParticipants(), (string) $foreignObject->getContent());
    }

    /** Revoked legacy API tokens are still rejected at the HTTP boundary. */
    public function test_revoked_legacy_token_is_rejected_over_http(): void
    {
        config(['auth.api_token_rotation.enabled' => true, 'auth.api_token_rotation.grace_minutes' => 0]);
        $token = 'legacy-caldav-http-token-454';
        $user = User::factory()->create([
            'email' => 'legacy@example.test',
            'is_official_user' => true,
            'api_token' => $token,
        ]);
        DB::table('calendar_connections')->insert([
            'user_id' => $user->getKey(),
            'title' => 'Kalender',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        self::assertIsString(LegacyApiTokenRotation::rotate($user));

        $response = $this->davRequest('PROPFIND', '/dav/', $user, $token, '', ['Depth' => '0']);
        $response->assertUnauthorized();
        self::assertStringContainsString('Pfarrplaner DAV', (string) $response->headers->get('WWW-Authenticate'));
    }

    /** Strict Eloquent mode must not drop calendar entries or duplicate shared services. */
    public function test_calendar_collection_contains_all_services_and_related_rites(): void
    {
        $cityA = City::factory()->create(['name' => 'Gemeinde A']);
        $cityB = City::factory()->create(['name' => 'Gemeinde B']);
        $user = User::factory()->create([
            'email' => 'multi@example.test',
            'is_official_user' => true,
        ]);
        $user->cities()->attach([
            $cityA->id => ['permission' => 'r'],
            $cityB->id => ['permission' => 'r'],
        ]);
        $token = $user->createToken('CalDAV-Multi')->plainTextToken;
        $connection = CalendarConnection::factory()->create([
            'user_id' => $user->getKey(),
            'title' => 'Mehrere Einträge',
            'include_hidden' => true,
            'include_alternate' => true,
            'include_vacations' => false,
            'include_rite_anniversaries' => true,
        ]);
        $connection->cities()->attach([
            $cityA->id => ['connection_type' => CalendarConnection::CONNECTION_TYPE_OWN],
            $cityB->id => ['connection_type' => CalendarConnection::CONNECTION_TYPE_OWN],
        ]);

        $serviceDate = now()->addDay()->setTime(10, 0);
        $serviceA = Service::factory()->create(['city_id' => $cityA->id, 'date' => $serviceDate]);
        $serviceB = Service::factory()->create(['city_id' => $cityB->id, 'date' => $serviceDate]);
        $sharedService = Service::factory()->create(['city_id' => $cityA->id, 'date' => $serviceDate]);
        $sharedService->relatedCities()->attach($cityB->id);
        $unrelatedService = Service::factory()->create(['city_id' => $cityA->id, 'date' => $serviceDate]);
        foreach ([$serviceA, $serviceB, $sharedService] as $service) {
            $service->participants()->attach($user->getKey(), ['category' => 'P']);
        }
        $baptism = Baptism::factory()->create([
            'city_id' => $cityA->id,
            'service_id' => $serviceA->id,
        ]);

        $connection = $connection->fresh();
        self::assertInstanceOf(CalendarConnection::class, $connection);
        self::assertSame(3, $connection->getSyncableServices()->count());

        $items = $connection->getCalendarItems();
        $uris = array_map(
            static function (DAVCalendarItem $item): string {
                $object = $item->toCalendarObject();
                $uri = $object['uri'] ?? null;
                self::assertIsString($uri);

                return $uri;
            },
            $items
        );

        self::assertCount(5, $items);
        self::assertCount(5, array_unique($uris));
        $serviceAId = $serviceA->getKey();
        $serviceBId = $serviceB->getKey();
        $sharedServiceId = $sharedService->getKey();
        $unrelatedServiceId = $unrelatedService->getKey();
        $baptismId = $baptism->getKey();
        self::assertIsInt($serviceAId);
        self::assertIsInt($serviceBId);
        self::assertIsInt($sharedServiceId);
        self::assertIsInt($unrelatedServiceId);
        self::assertIsInt($baptismId);
        self::assertContains('App-Models-Service--'.$serviceAId.'.ics', $uris);
        self::assertContains('App-Models-Service--'.$serviceBId.'.ics', $uris);
        self::assertContains('App-Models-Service--'.$sharedServiceId.'.ics', $uris);
        self::assertNotContains('App-Models-Service--'.$unrelatedServiceId.'.ics', $uris);
        self::assertContains('App-Models-Rites-Baptism--'.$baptismId.'--prep.ics', $uris);
        self::assertContains('App-Models-Rites-Baptism--'.$baptismId.'--anniv.ics', $uris);

        $response = $this->davRequest(
            'PROPFIND',
            $this->calendarPath($connection),
            $user,
            $token,
            '',
            ['Depth' => '1']
        );
        $response->assertStatus(207);
        $this->assertNoDavError($response);
        $body = (string) $response->getContent();
        foreach ($uris as $uri) {
            self::assertStringContainsString($uri, $body);
        }
    }

    /** Calendar generation reuses eager-loaded participant relations without per-service queries. */
    public function test_calendar_generation_does_not_query_participants_per_service(): void
    {
        $city = City::factory()->create(['name' => 'Gemeinde Abfragen']);
        $user = User::factory()->create([
            'email' => 'queries@example.test',
            'is_official_user' => true,
        ]);
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $connection = CalendarConnection::factory()->create([
            'user_id' => $user->getKey(),
            'title' => 'Viele Termine',
            'include_hidden' => true,
            'include_alternate' => false,
            'include_vacations' => false,
            'include_rite_anniversaries' => false,
        ]);
        $connection->cities()->attach($city->id, [
            'connection_type' => CalendarConnection::CONNECTION_TYPE_ALL,
        ]);
        $pastor = User::factory()->create();
        $organist = User::factory()->create();
        $sacristan = User::factory()->create();
        for ($index = 0; $index < 6; $index++) {
            $service = Service::factory()->create([
                'city_id' => $city->id,
                'date' => now()->addDays($index + 1)->setTime(10, 0),
                'time' => '10:00',
                'hidden' => false,
            ]);
            $service->participants()->attach($pastor->getKey(), ['category' => 'P']);
            $service->participants()->attach($organist->getKey(), ['category' => 'O']);
            $service->participants()->attach($sacristan->getKey(), ['category' => 'M']);
        }

        $freshConnection = $connection->fresh();
        self::assertInstanceOf(CalendarConnection::class, $freshConnection);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $items = $freshConnection->getCalendarItems();
        $queries = collect(DB::getQueryLog());
        DB::disableQueryLog();

        self::assertCount(6, $items);
        $participantQueries = $queries->filter(
            static fn (array $query): bool => str_contains((string) ($query['query'] ?? ''), 'service_user')
        );
        self::assertLessThanOrEqual(4, $participantQueries->count());
    }

    /** calendar-query REPORT must generate calendar objects only once per request. */
    public function test_calendar_query_report_reuses_generated_calendar_objects(): void
    {
        $city = City::factory()->create(['name' => 'Gemeinde REPORT']);
        $user = User::factory()->create([
            'email' => 'report@example.test',
            'is_official_user' => true,
        ]);
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $token = $user->createToken('CalDAV-Report')->plainTextToken;
        $connection = CalendarConnection::factory()->create([
            'user_id' => $user->getKey(),
            'title' => 'Report Kalender',
            'include_hidden' => true,
            'include_alternate' => false,
            'include_vacations' => false,
            'include_rite_anniversaries' => false,
        ]);
        $connection->cities()->attach($city->id, [
            'connection_type' => CalendarConnection::CONNECTION_TYPE_ALL,
        ]);
        $services = [];
        for ($index = 0; $index < 5; $index++) {
            $services[] = Service::factory()->create([
                'city_id' => $city->id,
                'date' => now()->addDays($index + 1)->setTime(10, 0),
                'time' => '10:00',
                'hidden' => false,
            ]);
        }
        $freshConnection = $connection->fresh();
        self::assertInstanceOf(CalendarConnection::class, $freshConnection);
        $reportBody = <<<'XML'
<?xml version="1.0"?>
<C:calendar-query xmlns:C="urn:ietf:params:xml:ns:caldav">
    <D:prop xmlns:D="DAV:">
        <D:getetag/>
    </D:prop>
    <C:filter>
        <C:comp-filter name="VCALENDAR">
            <C:comp-filter name="VEVENT">
            </C:comp-filter>
        </C:comp-filter>
    </C:filter>
</C:calendar-query>
XML;

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->davRequest(
            'REPORT',
            $this->calendarPath($freshConnection),
            $user,
            $token,
            $reportBody,
            ['Depth' => '1', 'Content-Type' => 'application/xml']
        );
        $queries = collect(DB::getQueryLog());
        DB::disableQueryLog();

        $response->assertStatus(207);
        $this->assertNoDavError($response);
        $content = (string) $response->getContent();
        $serviceQueries = $queries->filter(
            static fn (array $query): bool => str_contains((string) ($query['query'] ?? ''), 'from `services`')
        );
        self::assertLessThanOrEqual(2, $serviceQueries->count());
        foreach ($services as $service) {
            $serviceId = $service->getKey();
            self::assertIsInt($serviceId);
            self::assertStringContainsString('App-Models-Service--'.$serviceId.'.ics', $content);
        }
    }

    /** Alternating users in one application instance never leak calendar identities or data. */
    public function test_alternating_caldav_users_do_not_leak_calendar_data(): void
    {
        [$userA, $tokenA, $connectionA, $serviceA] = $this->calendarFixture('alpha@example.test', 'Alpha Kalender');
        [$userB, $tokenB, $connectionB, $serviceB] = $this->calendarFixture('beta@example.test', 'Beta Kalender');

        for ($round = 0; $round < 4; $round++) {
            $useA = $round % 2 === 0;
            $user = $useA ? $userA : $userB;
            $token = $useA ? $tokenA : $tokenB;
            $ownConnection = $useA ? $connectionA : $connectionB;
            $ownService = $useA ? $serviceA : $serviceB;
            $foreignConnection = $useA ? $connectionB : $connectionA;
            $foreignService = $useA ? $serviceB : $serviceA;

            $response = $this->davRequest(
                'REPORT',
                $this->calendarPath($ownConnection),
                $user,
                $token,
                <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">
  <d:prop><d:getetag/><c:calendar-data/></d:prop>
  <c:filter><c:comp-filter name="VCALENDAR"/></c:filter>
</c:calendar-query>
XML,
                ['Depth' => '1', 'Content-Type' => 'application/xml; charset=utf-8']
            );
            $response->assertStatus(207);
            $body = (string) $response->getContent();
            self::assertStringContainsString($this->objectUriFor($ownConnection), $body);
            self::assertStringNotContainsString($this->objectUriFor($foreignConnection), $body);
            self::assertStringNotContainsString($foreignService->titleTextWithParticipants(), $body);
        }

        $this->davRequest('PROPFIND', $this->calendarPath($connectionA), $userA, 'invalid-token', '', ['Depth' => '0'])
            ->assertUnauthorized();
    }

    /**
     * Creates a calendar-enabled official user, a token, a connection, and a service item.
     *
     * @param  string  $email  E-mail address used as CalDAV username.
     * @param  string  $title  Calendar connection title.
     * @return array{User, string, CalendarConnection, Service}
     */
    private function calendarFixture(
        string $email = 'calendar@example.test',
        string $title = 'Kalender'
    ): array {
        $city = City::factory()->create(['name' => 'Gemeinde '.$email]);
        $user = User::factory()->create([
            'email' => $email,
            'is_official_user' => true,
        ]);
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $token = $user->createToken('CalDAV-Test')->plainTextToken;
        $connection = CalendarConnection::factory()->create([
            'user_id' => $user->getKey(),
            'title' => $title,
            'include_hidden' => true,
            'include_alternate' => false,
            'include_vacations' => false,
            'include_rite_anniversaries' => false,
        ]);
        $connection->cities()->attach($city->id, ['connection_type' => CalendarConnection::CONNECTION_TYPE_ALL]);
        $service = Service::factory()->create([
            'city_id' => $city->id,
            'date' => now()->addDay()->setTime(10, 0),
            'time' => '10:00',
            'title' => 'Gottesdienst '.$title,
            'hidden' => false,
        ]);
        $freshConnection = $connection->fresh();
        self::assertInstanceOf(CalendarConnection::class, $freshConnection);

        return [$user, $token, $freshConnection, $service];
    }

    /**
     * Resolves the URL path of a connection's CalDAV calendar collection.
     *
     * @param  CalendarConnection  $connection  Calendar connection.
     * @return string Absolute path beginning with /dav/.
     */
    private function calendarPath(CalendarConnection $connection): string
    {
        $path = parse_url($connection->uri, PHP_URL_PATH);
        self::assertIsString($path);

        return Str::finish($path, '/');
    }

    /**
     * Returns the expected DAV object URI of the first service item in a connection.
     *
     * @param  CalendarConnection  $connection  Calendar connection.
     * @return string Calendar object basename with .ics suffix.
     */
    private function objectUriFor(CalendarConnection $connection): string
    {
        $items = $connection->getCalendarItems();
        self::assertNotEmpty($items);

        return $this->objectUri($items[0]->toCalendarObject());
    }

    /**
     * Liefert die E-Mail-Adresse eines Testbenutzers als Zeichenkette.
     *
     * @param  User  $user  Testbenutzer.
     * @return string E-Mail-Adresse.
     */
    private function userEmail(User $user): string
    {
        $email = $user->email;
        self::assertIsString($email);

        return $email;
    }

    /**
     * Liefert die Objekt-URI aus einem serialisierten Kalendereintrag.
     *
     * @param  array<string, mixed>  $object  Kalenderobjekt aus dem Backend.
     * @return string Objekt-URI.
     */
    private function objectUri(array $object): string
    {
        $uri = $object['uri'] ?? null;
        self::assertIsString($uri);

        return $uri;
    }

    /**
     * Sends a DAV request with optional Basic authentication and custom headers.
     *
     * @param  string  $method  HTTP verb.
     * @param  string  $uri  Request URI.
     * @param  User|null  $user  Basic auth user or null for anonymous requests.
     * @param  string|null  $token  Basic auth password or null for anonymous requests.
     * @param  string  $content  Raw request body.
     * @param  array<string, string>  $headers  Additional request headers.
     * @return TestResponse<SymfonyResponse> Laravel test response.
     */
    private function davRequest(
        string $method,
        string $uri,
        ?User $user,
        ?string $token,
        string $content = '',
        array $headers = []
    ): TestResponse {
        if ($user !== null && $token !== null) {
            $email = $this->userEmail($user);
            $headers['Authorization'] = 'Basic '.base64_encode($email.':'.$token);
        }

        $server = [];
        foreach ($headers as $name => $value) {
            $key = strtoupper(str_replace('-', '_', $name));
            if (! str_starts_with($key, 'HTTP_') && $key !== 'CONTENT_TYPE' && $key !== 'REMOTE_ADDR') {
                $key = 'HTTP_'.$key;
            }
            $server[$key] = $value;
        }

        return $this->call($method, $uri, [], [], [], $server, $content);
    }

    /**
     * Asserts that a DAV response body is parseable XML and contains no DAV error element.
     *
     * @param  TestResponse<SymfonyResponse>  $response  DAV response.
     * @param  bool  $requireResponses  Whether at least one DAV response element is required.
     */
    private function assertNoDavError(TestResponse $response, bool $requireResponses = true): void
    {
        $body = (string) $response->getContent();
        self::assertStringNotContainsString('<d:error', $body);
        $document = new DOMDocument;
        $loaded = @$document->loadXML($body);
        self::assertTrue($loaded, 'DAV response must contain valid XML.');
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('d', 'DAV:');
        $errors = $xpath->query('//d:error');
        self::assertNotFalse($errors);
        self::assertSame(0, $errors->length);
        if ($requireResponses) {
            $responses = $xpath->query('//d:response');
            self::assertNotFalse($responses);
            self::assertGreaterThan(0, $responses->length);
        }
    }
}
