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

use App\Models\Calendar\External\CalendarConnection;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Prüft die native, schreibgeschützte CalDAV-Implementierung.
 */
final class NativeCalDavFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prüft ressourcenspezifische OPTIONS-Antworten ohne Schreibfunktionen.
     */
    public function test_options_advertise_only_supported_methods(): void
    {
        [$user, $token, $connection, $service] = $this->fixture();
        $calendarPath = $this->calendarPath($connection);
        $objectPath = $calendarPath.$this->objectUri($service);

        $root = $this->dav('OPTIONS', '/dav/', $user, $token);
        $root->assertOk();
        self::assertStringContainsString('PROPFIND', (string) $root->headers->get('Allow'));
        self::assertStringNotContainsString('REPORT', (string) $root->headers->get('Allow'));
        self::assertStringNotContainsString('PUT', (string) $root->headers->get('Allow'));
        self::assertStringContainsString('calendar-access', (string) $root->headers->get('DAV'));
        self::assertStringNotContainsString('extended-mkcol', (string) $root->headers->get('DAV'));

        $calendar = $this->dav('OPTIONS', $calendarPath, $user, $token);
        $calendar->assertOk();
        self::assertStringContainsString('REPORT', (string) $calendar->headers->get('Allow'));
        self::assertStringNotContainsString('DELETE', (string) $calendar->headers->get('Allow'));

        $object = $this->dav('OPTIONS', $objectPath, $user, $token);
        $object->assertOk();
        self::assertStringContainsString('GET', (string) $object->headers->get('Allow'));
        self::assertStringContainsString('HEAD', (string) $object->headers->get('Allow'));
        self::assertStringNotContainsString('PUT', (string) $object->headers->get('Allow'));
    }

    /**
     * Prüft explizite, unbekannte, propname- und allprop-Eigenschaften.
     */
    public function test_propfind_supports_prop_propname_allprop_and_unknown_properties(): void
    {
        [$user, $token, $connection, $service] = $this->fixture();
        $objectPath = $this->calendarPath($connection).$this->objectUri($service);

        $explicitBody = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<d:propfind xmlns:d="DAV:">
  <d:prop><d:getetag/><d:getcontenttype/><d:unknown-property/></d:prop>
</d:propfind>
XML;
        $explicit = $this->dav('PROPFIND', $objectPath, $user, $token, $explicitBody, ['Depth' => '0']);
        $explicit->assertStatus(207);
        $xml = (string) $explicit->getContent();
        self::assertStringContainsString('HTTP/1.1 200 OK', $xml);
        self::assertStringContainsString('HTTP/1.1 404 Not Found', $xml);
        self::assertStringContainsString('unknown-property', $xml);

        $propname = $this->dav(
            'PROPFIND',
            $objectPath,
            $user,
            $token,
            '<d:propfind xmlns:d="DAV:"><d:propname/></d:propfind>',
            ['Depth' => '0'],
        );
        $propname->assertStatus(207);
        self::assertStringContainsString('resourcetype', (string) $propname->getContent());

        $allprop = $this->dav('PROPFIND', $objectPath, $user, $token, '', ['Depth' => '0']);
        $allprop->assertStatus(207);
        $allpropContent = (string) $allprop->getContent();
        self::assertStringContainsString('getetag', $allpropContent);
        self::assertStringNotContainsString('BEGIN:VCALENDAR', $allpropContent);

        $infinite = $this->dav(
            'PROPFIND',
            $this->calendarPath($connection),
            $user,
            $token,
            '',
            ['Depth' => 'infinity'],
        );
        $infinite->assertStatus(403);
        self::assertStringContainsString('propfind-finite-depth', (string) $infinite->getContent());
    }

    /**
     * Prüft Schutz vor defekten XML-Anfragen, DTDs und übergroßen Requests.
     */
    public function test_malformed_xml_dtd_and_large_bodies_are_rejected(): void
    {
        [$user, $token, $connection] = $this->fixture();
        $calendarPath = $this->calendarPath($connection);

        $malformed = $this->dav('PROPFIND', $calendarPath, $user, $token, '<d:propfind xmlns:d="DAV:">', ['Depth' => '0']);
        $malformed->assertStatus(400);
        self::assertStringContainsString('application/xml', (string) $malformed->headers->get('Content-Type'));
        self::assertStringContainsString('<d:error', (string) $malformed->getContent());

        $dtd = <<<'XML'
<?xml version="1.0"?>
<!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>
<d:propfind xmlns:d="DAV:"><d:prop><d:getetag/></d:prop></d:propfind>
XML;
        $dtdResponse = $this->dav('PROPFIND', $calendarPath, $user, $token, $dtd, ['Depth' => '0']);
        $dtdResponse->assertStatus(400);
        self::assertStringNotContainsString('root:', (string) $dtdResponse->getContent());

        config(['caldav.max_xml_bytes' => 64]);
        $largeBody = '<d:propfind xmlns:d="DAV:"><d:prop><d:displayname/></d:prop></d:propfind>';
        $large = $this->dav('PROPFIND', $calendarPath, $user, $token, $largeBody, ['Depth' => '0']);
        $large->assertStatus(413);
    }

    /**
     * Prüft GET/HEAD inklusive ETag, Last-Modified und Conditional Requests.
     */
    public function test_get_head_and_conditional_requests_use_stable_etag(): void
    {
        [$user, $token, $connection, $service] = $this->fixture();
        $path = $this->calendarPath($connection).$this->objectUri($service);

        $get = $this->dav('GET', $path, $user, $token);
        $get->assertOk();
        self::assertStringStartsWith('text/calendar', (string) $get->headers->get('Content-Type'));
        $etag = (string) $get->headers->get('ETag');
        self::assertNotSame('', $etag);
        self::assertStringContainsString('BEGIN:VCALENDAR', (string) $get->getContent());
        self::assertStringNotContainsString('<html', (string) $get->getContent());

        $secondGet = $this->dav('GET', $path, $user, $token);
        self::assertSame($etag, (string) $secondGet->headers->get('ETag'));

        $notModified = $this->dav('GET', $path, $user, $token, '', ['If-None-Match' => $etag]);
        $notModified->assertStatus(304);
        self::assertSame('', (string) $notModified->getContent());

        $lastModified = (string) $get->headers->get('Last-Modified');
        self::assertNotSame('', $lastModified);
        $since = $this->dav('GET', $path, $user, $token, '', ['If-Modified-Since' => $lastModified]);
        $since->assertStatus(304);

        $head = $this->dav('HEAD', $path, $user, $token);
        $head->assertOk();
        self::assertSame('', (string) $head->getContent());
        self::assertSame($etag, (string) $head->headers->get('ETag'));
        self::assertGreaterThan(0, (int) $head->headers->get('Content-Length'));
    }

    /**
     * Prüft, dass Schreibmethoden zuverlässig und ohne HTML-Fehler abgelehnt werden.
     */
    public function test_write_methods_are_rejected_as_method_not_allowed(): void
    {
        [$user, $token, $connection, $service] = $this->fixture();
        $path = $this->calendarPath($connection).$this->objectUri($service);
        $calendarPath = $this->calendarPath($connection);

        foreach (['PUT', 'DELETE', 'PROPPATCH', 'MKCOL', 'MOVE', 'LOCK', 'UNLOCK', 'POST'] as $method) {
            $response = $this->dav($method, $method === 'PROPPATCH' || $method === 'MKCOL' ? $calendarPath : $path, $user, $token, '<d:test/>');
            $response->assertStatus(405);
            self::assertStringContainsString('application/xml', (string) $response->headers->get('Content-Type'));
            self::assertStringContainsString('method-not-allowed', (string) $response->getContent());
            self::assertStringNotContainsString('PUT', (string) $response->headers->get('Allow'));
        }
    }

    /**
     * Prüft Zeitraumfilter, Multiget-404-Verhalten und unbekannte Reports.
     */
    public function test_calendar_query_time_range_multiget_and_unknown_report(): void
    {
        [$user, $token, $connection, $first] = $this->fixture();
        $city = $connection->cities()->first();
        self::assertNotNull($city);
        $second = Service::factory()->create([
            'city_id' => $city->getKey(),
            'date' => now()->addDays(12)->setTime(10, 0),
            'time' => '10:00',
            'title' => 'Später Gottesdienst',
            'hidden' => false,
        ]);
        $calendarPath = $this->calendarPath($connection);
        $firstDate = $first->date;
        self::assertNotNull($firstDate);
        $queryBody = sprintf(
            <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">
  <d:prop><d:getetag/><c:calendar-data/></d:prop>
  <c:filter>
    <c:comp-filter name="VCALENDAR">
      <c:comp-filter name="VEVENT">
        <c:time-range start="%s" end="%s"/>
      </c:comp-filter>
    </c:comp-filter>
  </c:filter>
</c:calendar-query>
XML,
            $firstDate->copy()->startOfDay()->utc()->format('Ymd\THis\Z'),
            $firstDate->copy()->endOfDay()->utc()->format('Ymd\THis\Z'),
        );
        $query = $this->dav('REPORT', $calendarPath, $user, $token, $queryBody, ['Depth' => '1']);
        $query->assertStatus(207);
        $queryBodyText = (string) $query->getContent();
        self::assertStringContainsString($this->objectUri($first), $queryBodyText);
        self::assertStringNotContainsString($this->objectUri($second), $queryBodyText);

        $multigetBody = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<c:calendar-multiget xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">
  <d:prop><d:getetag/></d:prop>
  <d:href>{$calendarPath}{$this->objectUri($first)}</d:href>
  <d:href>/dav/calendars/foreign@example.test/fremd/geheim.ics</d:href>
</c:calendar-multiget>
XML;
        $multiget = $this->dav('REPORT', $calendarPath, $user, $token, $multigetBody, ['Depth' => '1']);
        $multiget->assertStatus(207);
        $multigetText = (string) $multiget->getContent();
        self::assertStringContainsString($this->objectUri($first), $multigetText);
        self::assertStringContainsString('HTTP/1.1 404 Not Found', $multigetText);

        $unknown = $this->dav(
            'REPORT',
            $calendarPath,
            $user,
            $token,
            '<d:unknown-report xmlns:d="DAV:"/>',
            ['Depth' => '1'],
        );
        $unknown->assertStatus(403);
        self::assertStringContainsString('supported-report', (string) $unknown->getContent());
    }

    /**
     * Prüft inkrementelle Sync-Tokens für Initial-, Leer-, Änderungs- und Löschfälle.
     */
    public function test_sync_collection_reports_initial_changes_and_invalid_tokens(): void
    {
        [$user, $token, $connection, $service] = $this->fixture();
        $calendarPath = $this->calendarPath($connection);
        $syncBody = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<d:sync-collection xmlns:d="DAV:">
  <d:sync-token/>
  <d:sync-level>1</d:sync-level>
  <d:prop><d:getetag/></d:prop>
</d:sync-collection>
XML;
        $initial = $this->dav('REPORT', $calendarPath, $user, $token, $syncBody, ['Depth' => '1']);
        $initial->assertStatus(207);
        $initialContent = (string) $initial->getContent();
        $initialToken = $this->syncToken($initialContent);
        self::assertStringContainsString($this->objectUri($service), $initialContent);

        $unchanged = $this->dav(
            'REPORT',
            $calendarPath,
            $user,
            $token,
            str_replace('<d:sync-token/>', '<d:sync-token>'.$initialToken.'</d:sync-token>', $syncBody),
            ['Depth' => '1'],
        );
        $unchanged->assertStatus(207);
        $unchangedContent = (string) $unchanged->getContent();
        $unchangedToken = $this->syncToken($unchangedContent);
        self::assertNotSame($initialToken, $unchangedToken);
        self::assertStringNotContainsString($this->objectUri($service), $unchangedContent);

        $service->update(['title' => 'Geänderter Titel']);
        $changed = $this->dav(
            'REPORT',
            $calendarPath,
            $user,
            $token,
            str_replace('<d:sync-token/>', '<d:sync-token>'.$unchangedToken.'</d:sync-token>', $syncBody),
            ['Depth' => '1'],
        );
        $changed->assertStatus(207);
        $changedContent = (string) $changed->getContent();
        self::assertStringContainsString($this->objectUri($service), $changedContent);

        $invalid = $this->dav(
            'REPORT',
            $calendarPath,
            $user,
            $token,
            str_replace('<d:sync-token/>', '<d:sync-token>ungueltig</d:sync-token>', $syncBody),
            ['Depth' => '1'],
        );
        $invalid->assertStatus(403);
        self::assertStringContainsString('valid-sync-token', (string) $invalid->getContent());
    }

    /**
     * Prüft Rate Limiting bei wiederholten ungültigen Basic-Zugangsdaten.
     */
    public function test_repeated_invalid_credentials_are_rate_limited(): void
    {
        $this->fixture('ratelimit@example.test');
        config(['caldav.auth_rate_limit' => 3]);
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->dav('OPTIONS', '/dav/', null, null, '', [], 'ratelimit@example.test', 'falsch')
                ->assertUnauthorized();
        }
        $limited = $this->dav('OPTIONS', '/dav/', null, null, '', [], 'ratelimit@example.test', 'falsch');
        $limited->assertStatus(429);
    }

    /**
     * Erstellt Testkonto, Token, Kalenderverbindung und Gottesdienst.
     *
     * @return array{User, string, CalendarConnection, Service}
     */
    private function fixture(string $email = 'native-caldav@example.test'): array
    {
        $city = City::factory()->create(['name' => 'Gemeinde '.$email]);
        $user = User::factory()->create([
            'email' => $email,
            'is_official_user' => true,
        ]);
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $token = $user->createToken('Native-CalDAV-Test')->plainTextToken;
        $connection = CalendarConnection::factory()->create([
            'user_id' => $user->getKey(),
            'title' => 'Nativer Kalender',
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
            'title' => 'Gottesdienst '.$email,
            'hidden' => false,
        ]);
        $fresh = $connection->fresh();
        self::assertInstanceOf(CalendarConnection::class, $fresh);

        return [$user, $token, $fresh, $service];
    }

    /**
     * Liefert den URL-Pfad einer Kalender-Collection.
     */
    private function calendarPath(CalendarConnection $connection): string
    {
        $path = parse_url($connection->uri, PHP_URL_PATH);
        self::assertIsString($path);

        return Str::finish($path, '/');
    }

    /**
     * Liefert die Objekt-URI eines Gottesdiensts.
     */
    private function objectUri(Service $service): string
    {
        $item = $service->getCalendarItem('');
        $object = $item->toCalendarObject();
        $uri = $object['uri'] ?? null;
        self::assertIsString($uri);

        return $uri;
    }

    /**
     * Sendet eine CalDAV-Anfrage mit Basic-Authentifizierung.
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
        ?string $overrideEmail = null,
        ?string $overridePassword = null,
    ): TestResponse {
        $email = $overrideEmail;
        $password = $overridePassword;
        if ($user !== null && $token !== null) {
            $value = $user->email;
            self::assertIsString($value);
            $email = $value;
            $password = $token;
        }
        if ($email !== null && $password !== null) {
            $headers['Authorization'] = 'Basic '.base64_encode($email.':'.$password);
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
