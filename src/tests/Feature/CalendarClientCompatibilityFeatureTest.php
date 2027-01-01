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

use App\Calendar\Services\CalendarProjectionService;
use App\Calendar\Services\RecurrenceExceptionService;
use App\Models\Calendar\External\CalendarConnection;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Simuliert die DAVx5-, Thunderbird-, Apple- und KDE/Evolution-Protokollabläufe automatisiert.
 */
final class CalendarClientCompatibilityFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        foreach (range(2024, 2029) as $year) {
            Storage::put("liturgy/{$year}.json", '{"Tage":[]}');
        }
        Storage::put('liturgy/.json', '{"Tage":[]}');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-01 12:00:00', 'Europe/Berlin'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_caldav_client_workflow_supports_discovery_multiple_calendars_sync_update_delete_and_readonly(): void
    {
        $cityA = City::factory()->createOne(['name' => 'Gemeinde A']);
        $cityB = City::factory()->createOne(['name' => 'Gemeinde B']);
        $user = User::factory()->createOne([
            'email' => 'client@example.test',
            'is_official_user' => true,
            'first_name' => 'Klara',
            'last_name' => 'Client',
        ]);
        $user->cities()->attach([
            $cityA->id => ['permission' => 'r'],
            $cityB->id => ['permission' => 'r'],
        ]);
        $token = $user->createToken('CalDAV-Client')->plainTextToken;
        $connectionA = CalendarConnection::factory()->createOne([
            'user_id' => $user->getKey(),
            'title' => 'Kalender A',
            'include_hidden' => true,
            'include_alternate' => false,
            'include_vacations' => false,
            'include_rite_anniversaries' => false,
        ]);
        $connectionA->cities()->attach($cityA->id, ['connection_type' => CalendarConnection::CONNECTION_TYPE_ALL]);
        $connectionB = CalendarConnection::factory()->createOne([
            'user_id' => $user->getKey(),
            'title' => 'Kalender B',
            'include_hidden' => true,
            'include_alternate' => false,
            'include_vacations' => false,
            'include_rite_anniversaries' => false,
        ]);
        $connectionB->cities()->attach($cityB->id, ['connection_type' => CalendarConnection::CONNECTION_TYPE_ALL]);
        $serviceA = Service::factory()->createOne([
            'city_id' => $cityA->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'title' => 'Client-Gottesdienst A',
            'hidden' => false,
        ]);
        $serviceB = Service::factory()->createOne([
            'city_id' => $cityB->id,
            'date' => CarbonImmutable::parse('2026-06-08 10:00:00', 'Europe/Berlin')->utc(),
            'title' => 'Client-Gottesdienst B',
            'hidden' => false,
        ]);
        $connectionA = $connectionA->fresh();
        $connectionB = $connectionB->fresh();
        self::assertInstanceOf(CalendarConnection::class, $connectionA);
        self::assertInstanceOf(CalendarConnection::class, $connectionB);
        $pathA = $this->calendarPath($connectionA);
        $pathB = $this->calendarPath($connectionB);

        $email = (string) $user->email;
        $root = $this->dav('PROPFIND', '/dav/', $user, $token, '', ['Depth' => '0']);
        $root->assertStatus(207);
        self::assertStringContainsString('/dav/principals/'.$email.'/', $this->responseContent($root));

        $home = $this->dav('PROPFIND', '/dav/calendars/'.$email.'/', $user, $token, '', ['Depth' => '1']);
        $home->assertStatus(207);
        $homeBody = $this->responseContent($home);
        self::assertStringContainsString('calendar-home-set', $homeBody);
        self::assertStringContainsString($pathA, $homeBody);
        self::assertStringContainsString($pathB, $homeBody);

        $calendarOptions = $this->dav('OPTIONS', $pathA, $user, $token);
        $calendarOptions->assertOk();
        self::assertStringContainsString('REPORT', (string) $calendarOptions->headers->get('Allow'));
        self::assertStringNotContainsString('DELETE', (string) $calendarOptions->headers->get('Allow'));

        $syncBody = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<d:sync-collection xmlns:d="DAV:">
  <d:sync-token/>
  <d:sync-level>1</d:sync-level>
  <d:prop><d:getetag/></d:prop>
</d:sync-collection>
XML;
        $initial = $this->dav('REPORT', $pathA, $user, $token, $syncBody, ['Depth' => '1']);
        $initial->assertStatus(207);
        $initialBody = $this->responseContent($initial);
        $uriA = $this->objectUri($serviceA);
        $uriB = $this->objectUri($serviceB);
        self::assertStringContainsString($uriA, $initialBody);
        self::assertStringNotContainsString($uriB, $initialBody);
        $syncToken = $this->syncToken($initialBody);

        $get = $this->dav('GET', $pathA.$uriA, $user, $token);
        $get->assertOk();
        self::assertStringStartsWith('text/calendar', (string) $get->headers->get('Content-Type'));
        self::assertStringContainsString('SUMMARY:Client-Gottesdienst A', $this->responseContent($get));
        $etag = (string) $get->headers->get('ETag');
        self::assertNotSame('', $etag);
        self::assertStringContainsString('no-cache', (string) $get->headers->get('Cache-Control'));

        $notModified = $this->dav('GET', $pathA.$uriA, $user, $token, '', ['If-None-Match' => $etag]);
        $notModified->assertStatus(304);
        self::assertSame('', $this->responseContent($notModified));

        $head = $this->dav('HEAD', $pathA.$uriA, $user, $token);
        $head->assertOk();
        self::assertSame('', $this->responseContent($head));
        self::assertSame($etag, (string) $head->headers->get('ETag'));

        $wrongObject = $this->dav('GET', $pathB.$uriA, $user, $token);
        $wrongObject->assertNotFound();
        self::assertStringNotContainsString('BEGIN:VCALENDAR', $this->responseContent($wrongObject));

        $readonly = $this->dav('PUT', $pathA.$uriA, $user, $token, 'BEGIN:VCALENDAR');
        $readonly->assertStatus(405);
        self::assertStringContainsString('method-not-allowed', $this->responseContent($readonly));
        $this->dav('DELETE', $pathA.$uriA, $user, $token)->assertStatus(405);

        $serviceAId = $this->serviceId($serviceA);
        $serviceA->update(['title' => 'Client-Gottesdienst A geändert']);
        app(CalendarProjectionService::class)->projectSource('service', (string) $serviceAId);

        $changedGet = $this->dav('GET', $pathA.$uriA, $user, $token);
        $changedGet->assertOk();
        $changedEtag = (string) $changedGet->headers->get('ETag');
        self::assertNotSame($etag, $changedEtag);
        self::assertStringContainsString('SUMMARY:Client-Gottesdienst A geändert', $this->responseContent($changedGet));
        $this->dav('GET', $pathA.$uriA, $user, $token, '', ['If-None-Match' => $etag])->assertOk();

        $changedSync = $this->dav(
            'REPORT',
            $pathA,
            $user,
            $token,
            str_replace('<d:sync-token/>', '<d:sync-token>'.$syncToken.'</d:sync-token>', $syncBody),
            ['Depth' => '1'],
        );
        $changedSync->assertStatus(207);
        $changedBody = $this->responseContent($changedSync);
        self::assertStringContainsString($uriA, $changedBody);
        $changedToken = $this->syncToken($changedBody);

        $serviceA->delete();
        app(CalendarProjectionService::class)->projectSource('service', (string) $serviceAId);
        $deletedSync = $this->dav(
            'REPORT',
            $pathA,
            $user,
            $token,
            str_replace('<d:sync-token/>', '<d:sync-token>'.$changedToken.'</d:sync-token>', $syncBody),
            ['Depth' => '1'],
        );
        $deletedSync->assertStatus(207);
        self::assertStringContainsString($uriA, $this->responseContent($deletedSync));
        self::assertStringContainsString('404', $this->responseContent($deletedSync));
        $this->dav('GET', $pathA.$uriA, $user, $token)->assertNotFound();

        $this->dav('PROPFIND', '/dav/', $user, 'ungueltiges-token', '', ['Depth' => '0'])->assertUnauthorized();

        $user->tokens()->delete();
        $this->dav('OPTIONS', '/dav/', $user, $token)->assertUnauthorized();
    }

    public function test_ics_feed_preserves_legacy_uids_cache_validators_revocation_and_unique_addition_uids(): void
    {
        $city = City::factory()->createOne();
        $user = User::factory()->createOne();
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $token = $user->createToken('Kalender-Feed', ['calendar:feed'])->plainTextToken;
        $service = Service::factory()->createOne([
            'city_id' => $city->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;COUNT=2',
            'title' => 'Feed-Serie',
            'hidden' => false,
        ]);
        app(RecurrenceExceptionService::class)->addOccurrence(
            $service,
            CarbonImmutable::parse('2026-06-13 15:00:00', 'Europe/Berlin')->utc(),
            CarbonImmutable::parse('2026-06-13 16:00:00', 'Europe/Berlin')->utc(),
        );
        $serviceId = $this->serviceId($service);
        app(CalendarProjectionService::class)->projectSource('service', (string) $serviceId);

        $route = [
            'user' => $user->id,
            'token' => $token,
            'key' => 'allServices',
            'cities' => (string) $city->id,
        ];
        $response = $this->get(route('ical.export', $route));
        $response->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
        $cacheControl = (string) $response->headers->get('Cache-Control');
        self::assertStringContainsString('private', $cacheControl);
        self::assertStringContainsString('no-cache', $cacheControl);
        $content = $this->responseContent($response);
        $host = $this->host();
        self::assertStringContainsString('UID:'.$serviceId.'@'.$host, $content);
        self::assertStringContainsString('UID:'.$serviceId.'--add-', $content);
        self::assertStringContainsString('RRULE:FREQ=WEEKLY;COUNT=2', $content);
        self::assertSame(1, substr_count($content, 'UID:'.$serviceId.'@'.$host));
        $etag = (string) $response->headers->get('ETag');
        self::assertNotSame('', $etag);

        $notModified = $this->withHeaders(['If-None-Match' => 'W/'.$etag])->get(route('ical.export', $route));
        $notModified->assertStatus(304);
        self::assertSame($etag, (string) $notModified->headers->get('ETag'));
        self::assertStringContainsString('no-cache', (string) $notModified->headers->get('Cache-Control'));

        $service->update(['title' => 'Feed-Serie geändert']);
        app(CalendarProjectionService::class)->projectSource('service', (string) $serviceId);
        $updated = $this->get(route('ical.export', $route));
        $updated->assertOk();
        self::assertNotSame($etag, (string) $updated->headers->get('ETag'));
        self::assertStringContainsString('SUMMARY:Feed-Serie geändert', $this->responseContent($updated));
        $this->withHeaders(['If-None-Match' => $etag])->get(route('ical.export', $route))->assertOk();

        $private = $this->get(route('ical.private', ['name' => 'Test', 'token' => $token]));
        $private->assertOk();
        self::assertStringContainsString('BEGIN:VCALENDAR', $this->responseContent($private));

        $this->withToken($token)->getJson(route('api.calendar.entries', [
            'from' => '2026-06-01',
            'to' => '2026-06-30',
        ]))->assertUnauthorized();

        $user->tokens()->delete();
        $this->get(route('ical.private', ['name' => 'Test', 'token' => $token]))->assertUnauthorized();
        $this->get(route('ical.export', $route))->assertForbidden();
    }

    public function test_same_authorized_entry_is_consistent_across_ics_caldav_json_and_embed(): void
    {
        $city = City::factory()->createOne(['name' => 'Einheitsstadt']);
        $user = User::factory()->createOne([
            'email' => 'einheit@example.test',
            'is_official_user' => true,
        ]);
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $token = $user->createToken('Einheitstest')->plainTextToken;
        $connection = CalendarConnection::factory()->createOne([
            'user_id' => $user->getKey(),
            'title' => 'Einheitskalender',
            'include_hidden' => false,
            'include_alternate' => false,
            'include_vacations' => false,
            'include_rite_anniversaries' => false,
        ]);
        $connection->cities()->attach($city->id, ['connection_type' => CalendarConnection::CONNECTION_TYPE_ALL]);
        $service = Service::factory()->createOne([
            'city_id' => $city->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'title' => 'EinheitsGD',
            'description' => 'Einheitliche Beschreibung',
            'special_location' => 'Stadtkirche',
            'hidden' => false,
        ]);
        $connection = $connection->fresh();
        self::assertInstanceOf(CalendarConnection::class, $connection);

        $ics = $this->get(route('ical.export', [
            'user' => $user->id,
            'token' => $token,
            'key' => 'allServices',
            'cities' => (string) $city->id,
        ]));
        $ics->assertOk();
        $icsContent = $this->responseContent($ics);
        self::assertStringContainsString('SUMMARY:EinheitsGD', $icsContent);
        self::assertStringContainsString('LOCATION:Stadtkirche', $icsContent);

        $path = $this->calendarPath($connection).$this->objectUri($service);
        $caldav = $this->dav('GET', $path, $user, $token);
        $caldav->assertOk();
        $caldavContent = $this->responseContent($caldav);
        self::assertStringContainsString('SUMMARY:EinheitsGD', $caldavContent);
        self::assertStringContainsString('LOCATION:Stadtkirche', $caldavContent);

        $json = $this->withToken($token)->getJson(route('api.calendar.entries', [
            'from' => '2026-06-01 00:00:00',
            'to' => '2026-06-30 23:59:59',
        ]));
        $json->assertOk();
        $json->assertJsonFragment(['location' => 'Stadtkirche']);
        self::assertStringContainsString('EinheitsGD', $this->responseContent($json));

        $embed = $this->get(route('embed.table-cities', [
            'ids' => (string) $city->id,
            'limit' => 5,
        ]));
        $embed->assertOk()
            ->assertSee('EinheitsGD')
            ->assertSee('Stadtkirche');
    }

    /**
     * Liefert den Kalenderpfad einer Verbindung.
     */
    private function calendarPath(CalendarConnection $connection): string
    {
        $path = parse_url($connection->uri, PHP_URL_PATH);
        self::assertIsString($path);

        return Str::finish($path, '/');
    }

    /**
     * Liefert die Legacy-Objekt-URI eines Gottesdiensts.
     */
    private function objectUri(Service $service): string
    {
        return 'App-Models-Service--'.$this->serviceId($service).'.ics';
    }

    /**
     * Liefert die ganzzahlige Kennung eines Testgottesdiensts.
     */
    private function serviceId(Service $service): int
    {
        $serviceId = $service->getKey();
        self::assertIsInt($serviceId);

        return $serviceId;
    }

    /**
     * Liest den Inhalt einer Testantwort als Zeichenkette.
     *
     * @param  TestResponse<Response>  $response  Zu prüfende Antwort.
     */
    private function responseContent(TestResponse $response): string
    {
        $content = $response->getContent();
        self::assertIsString($content);

        return $content;
    }

    /**
     * Liest den Host für Legacy-UIDs aus der Anwendungskonfiguration.
     */
    private function host(): string
    {
        $url = config('app.url');
        $host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;

        return is_string($host) && $host !== '' ? $host : 'pfarrplaner';
    }

    /**
     * Sendet eine DAV-Anfrage mit optionaler HTTP-Basic-Authentifizierung.
     *
     * @param  array<string, string>  $headers  Zusätzliche Header.
     * @return TestResponse<Response> Antwort.
     */
    private function dav(
        string $method,
        string $uri,
        ?User $user,
        ?string $token,
        string $content = '',
        array $headers = [],
    ): TestResponse {
        if ($user !== null && $token !== null) {
            $headers['Authorization'] = 'Basic '.base64_encode((string) $user->email.':'.$token);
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
     * Liest den Sync-Token aus einer Multi-Status-Antwort.
     */
    private function syncToken(string $xml): string
    {
        $document = new DOMDocument;
        self::assertTrue($document->loadXML($xml));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('d', 'DAV:');
        $nodes = $xpath->query('//d:sync-token');
        self::assertNotFalse($nodes);
        $node = $nodes->item(0);
        self::assertInstanceOf(DOMElement::class, $node);
        $value = trim($node->textContent);
        self::assertNotSame('', $value);

        return $value;
    }
}
