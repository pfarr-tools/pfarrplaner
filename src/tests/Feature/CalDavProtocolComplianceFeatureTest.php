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

use App\Calendar\Data\CalendarEntryData;
use App\Calendar\Serialization\ICalendarSerializer;
use App\Calendar\Services\RecurrenceExceptionService;
use App\Models\Calendar\CalendarDefinition;
use App\Models\Calendar\External\CalendarConnection;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Prüft die native CalDAV-Spezifikation über HTTP, Sicherheit, Sync und Grenzen.
 */
final class CalDavProtocolComplianceFeatureTest extends TestCase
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
        Carbon::setTestNow(CarbonImmutable::parse('2026-06-01 12:00:00', 'Europe/Berlin'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-01 12:00:00', 'Europe/Berlin'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_discovery_principal_properties_namespaces_and_url_encoding(): void
    {
        $email = 'client+tag@example.test';
        [$user, $token, $connection] = $this->fixture($email, 'Protokollkalender');
        $calendarPath = $this->calendarPath($connection);
        $principalPath = '/dav/principals/'.$email.'/';

        $anonymous = $this->dav('PROPFIND', '/dav/', null, null, '', ['Depth' => '0']);
        $anonymous->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Basic realm="Pfarrplaner DAV"');
        self::assertStringContainsString('no-store', (string) $anonymous->headers->get('Cache-Control'));
        self::assertNull($anonymous->headers->get('Location'));
        self::assertSame([], $anonymous->headers->getCookies());

        $wellKnown = $this->flushHeaders()->call('GET', '/.well-known/caldav');
        $wellKnown->assertStatus(301);
        self::assertStringEndsWith('/dav/', (string) $wellKnown->headers->get('Location'));
        self::assertSame([], $wellKnown->headers->getCookies());

        $wellKnownSlash = $this->flushHeaders()->call('HEAD', '/.well-known/caldav/');
        $wellKnownSlash->assertStatus(301);
        self::assertStringEndsWith('/dav/', (string) $wellKnownSlash->headers->get('Location'));

        $wellKnownPropfind = $this->flushHeaders()->call('PROPFIND', '/.well-known/caldav', [], [], [], [
            'HTTP_DEPTH' => '0',
        ]);
        $wellKnownPropfind->assertStatus(301);
        self::assertStringEndsWith('/dav/', (string) $wellKnownPropfind->headers->get('Location'));

        $rootBody = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<d:propfind xmlns:d="DAV:">
  <d:prop>
    <d:current-user-principal/>
    <d:principal-URL/>
    <d:displayname/>
    <d:unknown-property/>
  </d:prop>
</d:propfind>
XML;
        $root = $this->dav('PROPFIND', '/dav', $user, $token, $rootBody, ['Depth' => '0']);
        $root->assertStatus(207)
            ->assertHeader('Content-Type', 'application/xml; charset=utf-8');
        self::assertStringContainsString('private', (string) $root->headers->get('Cache-Control'));
        self::assertStringContainsString('no-cache', (string) $root->headers->get('Cache-Control'));
        self::assertSame([], $root->headers->getCookies());
        $rootXml = $this->xml($root);
        $rootXpath = $this->xpath($rootXml);
        self::assertSame('/dav/principals/'.$email.'/', $this->xpathText($rootXpath, '//d:response/d:propstat[1]/d:prop/d:current-user-principal/d:href'));
        self::assertSame('/dav/principals/'.$email.'/', $this->xpathText($rootXpath, '//d:response/d:propstat[1]/d:prop/d:principal-URL/d:href'));
        $unknownPropertyNodes = $rootXpath->query('//d:response/d:propstat[d:status="HTTP/1.1 404 Not Found"]/d:prop/d:unknown-property');
        self::assertNotFalse($unknownPropertyNodes);
        self::assertSame(1, $unknownPropertyNodes->length);
        self::assertSame('', $this->xpathText($rootXpath, '//d:response/d:propstat[d:status="HTTP/1.1 404 Not Found"]/d:prop/d:unknown-property'));

        $encodedPrincipal = '/dav/principals/'.str_replace('+', '%2B', $email).'/';
        $principalBody = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<d:propfind xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">
  <d:prop>
    <d:resourcetype/>
    <d:displayname/>
    <c:calendar-home-set/>
    <c:calendar-user-address-set/>
  </d:prop>
</d:propfind>
XML;
        $principal = $this->dav('PROPFIND', $encodedPrincipal, $user, $token, $principalBody, ['Depth' => '0']);
        $principal->assertStatus(207);
        $principalXpath = $this->xpath($this->xml($principal));
        self::assertSame($principalPath, $this->xpathText($principalXpath, '//d:response/d:href'));
        self::assertSame(1, $this->xpathCount($principalXpath, '//d:response/d:propstat/d:prop/d:resourcetype/d:principal'));
        self::assertSame('/dav/calendars/'.$email.'/', $this->xpathText($principalXpath, '//d:response/d:propstat/d:prop/c:calendar-home-set/d:href'));
        self::assertSame('mailto:'.$email, $this->xpathText($principalXpath, '//d:response/d:propstat/d:prop/c:calendar-user-address-set/d:href'));

        $homeBody = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<d:propfind xmlns:d="DAV:">
  <d:prop><d:displayname/><d:resourcetype/></d:prop>
</d:propfind>
XML;
        $home = $this->dav('PROPFIND', '/dav/calendars/'.$email.'/', $user, $token, $homeBody, ['Depth' => '1']);
        $home->assertStatus(207);
        $homeXml = $this->xml($home);
        $homeXpath = $this->xpath($homeXml);
        $responses = $homeXpath->query('//d:response');
        self::assertNotFalse($responses);
        self::assertSame(2, $responses->length);
        $hrefs = $homeXpath->query('//d:response/d:href');
        self::assertNotFalse($hrefs);
        $hrefValues = [];
        foreach ($hrefs as $href) {
            self::assertInstanceOf(DOMElement::class, $href);
            $hrefValues[] = trim($href->textContent);
        }
        self::assertContains('/dav/calendars/'.$email.'/', $hrefValues);
        self::assertContains($calendarPath, $hrefValues);

        $calendarBody = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<d:propfind xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav" xmlns:cs="http://calendarserver.org/ns/">
  <d:prop>
    <d:resourcetype/>
    <c:supported-calendar-component-set/>
    <d:supported-report-set/>
    <c:calendar-description/>
    <d:current-user-privilege-set/>
    <cs:getctag/>
    <d:sync-token/>
  </d:prop>
</d:propfind>
XML;
        $calendar = $this->dav('PROPFIND', $calendarPath, $user, $token, $calendarBody, ['Depth' => '0']);
        $calendar->assertStatus(207);
        $calendarXpath = $this->xpath($this->xml($calendar));
        self::assertNotFalse($calendarXpath->query('//d:response/d:propstat/d:prop/d:resourcetype/c:calendar'));
        self::assertSame('VEVENT', $this->xpathText($calendarXpath, '//d:response/d:propstat/d:prop/c:supported-calendar-component-set/c:comp/@name'));
        $reportNames = [];
        foreach ($calendarXpath->query('//d:response/d:propstat/d:prop/d:supported-report-set/d:supported-report/d:report/*') ?: [] as $report) {
            if ($report instanceof DOMElement) {
                $reportNames[] = $report->localName;
            }
        }
        self::assertSame(['calendar-query', 'calendar-multiget', 'sync-collection'], $reportNames);
        self::assertSame(1, $this->xpathCount($calendarXpath, '//d:response/d:propstat/d:prop/d:current-user-privilege-set/d:privilege/d:read'));
        self::assertNotSame('', $this->xpathText($calendarXpath, '//d:response/d:propstat/d:prop/cs:getctag'));
        self::assertStringStartsWith('urn:pfarrplaner:caldav:sync:', $this->xpathText($calendarXpath, '//d:response/d:propstat/d:prop/d:sync-token'));

        foreach ([
            '/dav/calendars/'.$email.'/../fremd/',
            '/dav/calendars/'.$email.'/protokollkalender/../',
            '/dav//calendars/'.$email.'/',
        ] as $malformed) {
            $this->dav('PROPFIND', $malformed, $user, $token, '', ['Depth' => '0'])
                ->assertNotFound();
        }
    }

    public function test_options_and_read_only_methods_match_implemented_features(): void
    {
        [$user, $token, $connection, $service] = $this->fixture();
        $calendarPath = $this->calendarPath($connection);
        $objectPath = $calendarPath.$this->objectUri($service);
        $expectedAllow = [
            '/dav/' => 'OPTIONS, PROPFIND',
            '/dav/principals/'.$this->email($user).'/' => 'OPTIONS, PROPFIND',
            '/dav/calendars/'.$this->email($user).'/' => 'OPTIONS, PROPFIND',
            $calendarPath => 'OPTIONS, PROPFIND, REPORT',
            $objectPath => 'OPTIONS, PROPFIND, GET, HEAD',
        ];

        foreach ($expectedAllow as $path => $allow) {
            $options = $this->dav('OPTIONS', $path, $user, $token);
            $options->assertOk();
            self::assertSame($allow, $options->headers->get('Allow'));
            self::assertSame('1, calendar-access, sync-collection', $options->headers->get('DAV'));
            self::assertSame('0', $options->headers->get('Content-Length'));
            self::assertStringContainsString('private', (string) $options->headers->get('Cache-Control'));
            self::assertSame([], $options->headers->getCookies());
        }

        foreach (['PUT', 'DELETE', 'PROPPATCH', 'MKCOL', 'COPY', 'MOVE', 'LOCK', 'UNLOCK', 'POST', 'PATCH'] as $method) {
            foreach ([$calendarPath, $objectPath, $calendarPath.'unbekannt.ics'] as $path) {
                $response = $this->dav($method, $path, $user, $token, '<d:test/>');
                $response->assertStatus(405);
                self::assertStringStartsWith('application/xml', (string) $response->headers->get('Content-Type'));
                self::assertStringContainsString('method-not-allowed', $this->responseContent($response));
                self::assertStringNotContainsString($method, (string) $response->headers->get('Allow'));
                self::assertStringNotContainsString('LOCK', (string) $response->headers->get('Allow'));
                self::assertStringNotContainsString('DELETE', (string) $response->headers->get('Allow'));
            }
        }

        $getCollection = $this->dav('GET', $calendarPath, $user, $token);
        $getCollection->assertStatus(405);
        self::assertSame('OPTIONS, PROPFIND, REPORT', $getCollection->headers->get('Allow'));
        $reportObject = $this->dav(
            'REPORT',
            $objectPath,
            $user,
            $token,
            '<c:calendar-query xmlns:c="urn:ietf:params:xml:ns:caldav" xmlns:d="DAV:"><d:prop><d:getetag/></d:prop><c:filter><c:comp-filter name="VCALENDAR"/></c:filter></c:calendar-query>',
            ['Depth' => '1'],
        );
        $reportObject->assertStatus(207);
        self::assertStringContainsString($objectPath, $this->responseContent($reportObject));
        $multigetSelf = $this->dav(
            'REPORT',
            $objectPath,
            $user,
            $token,
            '<?xml version="1.0"?><c:calendar-multiget xmlns:c="urn:ietf:params:xml:ns:caldav" xmlns:d="DAV:"><d:prop><d:getetag/></d:prop><d:href>'.$objectPath.'</d:href></c:calendar-multiget>',
            ['Depth' => '0'],
        );
        $multigetSelf->assertStatus(207);
        self::assertStringContainsString($objectPath, $this->responseContent($multigetSelf));
        $syncOnObject = $this->dav(
            'REPORT',
            $objectPath,
            $user,
            $token,
            '<d:sync-collection xmlns:d="DAV:"><d:sync-token/><d:sync-level>1</d:sync-level><d:prop><d:getetag/></d:prop></d:sync-collection>',
            ['Depth' => '0'],
        );
        $syncOnObject->assertStatus(403);
        self::assertStringContainsString('supported-report', $this->responseContent($syncOnObject));

        $this->dav('PROPFIND', $calendarPath, $user, $token, '', ['Depth' => '2'])->assertStatus(400);
        $infinite = $this->dav('PROPFIND', $calendarPath, $user, $token, '', ['Depth' => 'Infinity']);
        $infinite->assertStatus(403);
        self::assertStringContainsString('propfind-finite-depth', $this->responseContent($infinite));
        $this->dav('PROPFIND', $calendarPath, $user, $token, '', ['Depth' => '-1'])->assertStatus(400);

        $this->dav(
            'REPORT',
            $calendarPath,
            $user,
            $token,
            '<d:sync-collection xmlns:d="DAV:"><d:sync-token/><d:sync-level>1</d:sync-level><d:prop><d:getetag/></d:prop></d:sync-collection>',
            ['Depth' => 'infinity'],
        )->assertStatus(400);
    }

    public function test_sync_token_property_is_stable_usable_and_property_modes_follow_rfc6578(): void
    {
        [$user, $token, $connection, $service] = $this->fixture();
        $calendarPath = $this->calendarPath($connection);
        $objectUri = $this->objectUri($service);

        $syncPropertyBody = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<d:propfind xmlns:d="DAV:" xmlns:cs="http://calendarserver.org/ns/">
  <d:prop><d:sync-token/><cs:getctag/></d:prop>
</d:propfind>
XML;
        $first = $this->dav('PROPFIND', $calendarPath, $user, $token, $syncPropertyBody, ['Depth' => '0']);
        $first->assertStatus(207);
        $firstXpath = $this->xpath($this->xml($first));
        $syncToken = $this->xpathText($firstXpath, '//d:response/d:propstat/d:prop/d:sync-token[1]');
        $ctag = $this->xpathText($firstXpath, '//d:response/d:propstat/d:prop/cs:getctag');
        self::assertMatchesRegularExpression('/^urn:pfarrplaner:caldav:sync:[A-Za-z0-9]{64}$/', $syncToken);
        self::assertNotSame('', $ctag);

        $second = $this->dav('PROPFIND', $calendarPath, $user, $token, $syncPropertyBody, ['Depth' => '0']);
        $second->assertStatus(207);
        self::assertSame($syncToken, $this->xpathText($this->xpath($this->xml($second)), '//d:response/d:propstat/d:prop/d:sync-token[1]'));

        $allprop = $this->dav('PROPFIND', $calendarPath, $user, $token, '', ['Depth' => '0']);
        $allprop->assertStatus(207);
        $allpropXml = $this->xml($allprop);
        self::assertStringNotContainsString('<d:sync-token', $allpropXml);
        self::assertStringNotContainsString('<c:calendar-data', $allpropXml);
        self::assertStringContainsString('getctag', $allpropXml);

        $propname = $this->dav(
            'PROPFIND',
            $calendarPath,
            $user,
            $token,
            '<d:propfind xmlns:d="DAV:"><d:propname/></d:propfind>',
            ['Depth' => '0'],
        );
        $propname->assertStatus(207);
        $propnameXpath = $this->xpath($this->xml($propname));
        self::assertSame('', $this->xpathText($propnameXpath, '//d:response/d:propstat/d:prop/d:sync-token[1]'));
        self::assertSame('', $this->xpathText($propnameXpath, '//d:response/d:propstat/d:prop/cs:getctag'));
        self::assertNotFalse($propnameXpath->query('//d:response/d:propstat/d:prop/d:sync-token'));

        $syncBody = static fn (string $value): string => <<<XML
<?xml version="1.0" encoding="utf-8"?>
<d:sync-collection xmlns:d="DAV:">
  <d:sync-token>{$value}</d:sync-token>
  <d:sync-level>1</d:sync-level>
  <d:prop><d:getetag/></d:prop>
</d:sync-collection>
XML;
        $noChanges = $this->dav('REPORT', $calendarPath, $user, $token, $syncBody($syncToken), ['Depth' => '0']);
        $noChanges->assertStatus(207);
        $noChangesXml = $this->xml($noChanges);
        self::assertStringNotContainsString($objectUri, $noChangesXml);
        $nextToken = $this->xpathText($this->xpath($noChangesXml), '//d:sync-token');

        $service->update(['title' => 'Geänderter Protokolltermin']);
        $changed = $this->dav('REPORT', $calendarPath, $user, $token, $syncBody($syncToken), ['Depth' => '0']);
        $changed->assertStatus(207);
        self::assertStringContainsString($objectUri, $this->responseContent($changed));
        $changedToken = $this->xpathText($this->xpath($this->xml($changed)), '//d:sync-token');
        self::assertNotSame($syncToken, $changedToken);

        $service->delete();
        $deleted = $this->dav('REPORT', $calendarPath, $user, $token, $syncBody($changedToken), ['Depth' => '0']);
        $deleted->assertStatus(207);
        $deletedXml = $this->xml($deleted);
        self::assertStringContainsString($objectUri, $deletedXml);
        self::assertStringContainsString('HTTP/1.1 404 Not Found', $deletedXml);
        $afterDeleteToken = $this->xpathText($this->xpath($deletedXml), '//d:sync-token');
        $repeated = $this->dav('REPORT', $calendarPath, $user, $token, $syncBody($afterDeleteToken), ['Depth' => '0']);
        $repeated->assertStatus(207);
        self::assertStringNotContainsString($objectUri, $this->responseContent($repeated));

        $limitedBody = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<d:sync-collection xmlns:d="DAV:">
  <d:sync-token/><d:sync-level>1</d:sync-level>
  <d:limit><d:nresults>0</d:nresults></d:limit>
  <d:prop><d:getetag/></d:prop>
</d:sync-collection>
XML;
        $this->dav('REPORT', $calendarPath, $user, $token, $limitedBody, ['Depth' => '0'])->assertStatus(400);
        self::assertNotSame($nextToken, $afterDeleteToken);
    }

    public function test_calendar_query_filters_validate_reject_unsupported_and_apply_time_ranges(): void
    {
        [$user, $token, $connection, $first] = $this->fixture();
        $city = $connection->cities()->first();
        self::assertNotNull($city);
        $allDay = Service::factory()->createOne([
            'city_id' => $city->getKey(),
            'date' => CarbonImmutable::parse('2026-06-15 00:00:00', 'Europe/Berlin')->utc(),
            'time' => '00:00',
            'is_allday' => true,
            'title' => 'Ganztagsandacht',
            'hidden' => false,
        ]);
        $outside = Service::factory()->createOne([
            'city_id' => $city->getKey(),
            'date' => CarbonImmutable::parse('2026-07-15 10:00:00', 'Europe/Berlin')->utc(),
            'time' => '10:00',
            'title' => 'Später Gottesdienst',
            'hidden' => false,
        ]);
        $series = Service::factory()->createOne([
            'city_id' => $city->getKey(),
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'time' => '10:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
            'title' => 'Gottesdienstserie',
            'hidden' => false,
        ]);
        app(RecurrenceExceptionService::class)->moveOccurrence(
            $series,
            CarbonImmutable::parse('2026-06-14 10:00:00', 'Europe/Berlin')->utc(),
            CarbonImmutable::parse('2026-06-25 15:00:00', 'Europe/Berlin')->utc(),
            CarbonImmutable::parse('2026-06-25 16:00:00', 'Europe/Berlin')->utc(),
        );
        $calendarPath = $this->calendarPath($connection);

        $rangeQuery = static fn (string $start, string $end): string => <<<XML
<?xml version="1.0" encoding="utf-8"?>
<c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">
  <d:prop><d:getetag/><c:calendar-data/></d:prop>
  <c:filter>
    <c:comp-filter name="VCALENDAR">
      <c:comp-filter name="VEVENT">
        <c:time-range start="{$start}" end="{$end}"/>
      </c:comp-filter>
    </c:comp-filter>
  </c:filter>
</c:calendar-query>
XML;
        $june = $this->dav(
            'REPORT',
            $calendarPath,
            $user,
            $token,
            $rangeQuery('20260614T220000Z', '20260615T220000Z'),
            ['Depth' => '1'],
        );
        $june->assertStatus(207);
        $juneBody = $this->responseContent($june);
        self::assertStringContainsString($this->objectUri($allDay), $juneBody);
        self::assertStringNotContainsString($this->objectUri($outside), $juneBody);
        self::assertStringContainsString('UID:App-Models-Service--'.$this->serviceId($allDay).'@', $juneBody);

        $movedRange = $this->dav(
            'REPORT',
            $calendarPath,
            $user,
            $token,
            $rangeQuery('20260625T120000Z', '20260625T140000Z'),
            ['Depth' => '1'],
        );
        $movedRange->assertStatus(207);
        $movedBody = $this->responseContent($movedRange);
        self::assertStringContainsString('--move-', $movedBody);
        self::assertStringContainsString('RECURRENCE-ID', $movedBody);
        self::assertStringNotContainsString($this->objectUri($first), $movedBody);

        $all = $this->dav(
            'REPORT',
            $calendarPath,
            $user,
            $token,
            <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">
  <d:prop><d:getetag/></d:prop>
  <c:filter><c:comp-filter name="VCALENDAR"/></c:filter>
</c:calendar-query>
XML,
            ['Depth' => '1'],
        );
        $all->assertStatus(207);
        self::assertStringContainsString($this->objectUri($first), $this->responseContent($all));
        self::assertStringContainsString($this->objectUri($allDay), $this->responseContent($all));
        self::assertStringContainsString($this->objectUri($outside), $this->responseContent($all));

        $unsupportedFilters = [
            '<c:filter><c:comp-filter name="VCALENDAR"><c:comp-filter name="VTODO"/></c:comp-filter></c:filter>',
            '<c:filter><c:comp-filter name="VCALENDAR"><c:comp-filter name="VEVENT"><c:prop-filter name="SUMMARY"/></c:comp-filter></c:comp-filter></c:filter>',
            '<c:filter><c:comp-filter name="VCALENDAR"><c:comp-filter name="VEVENT"><c:is-not-defined/></c:comp-filter></c:comp-filter></c:filter>',
            '<c:filter><c:comp-filter name="OTHER"/></c:filter>',
        ];
        foreach ($unsupportedFilters as $filter) {
            $body = '<?xml version="1.0"?><c:calendar-query xmlns:c="urn:ietf:params:xml:ns:caldav" xmlns:d="DAV:"><d:prop><d:getetag/></d:prop>'.$filter.'</c:calendar-query>';
            $response = $this->dav('REPORT', $calendarPath, $user, $token, $body, ['Depth' => '1']);
            $response->assertStatus(403);
            self::assertStringContainsString('supported-filter', $this->responseContent($response));
        }

        $invalidRanges = [
            '<c:time-range/>',
            '<c:time-range start="20260615T220000Z" end="20260615T220000Z"/>',
            '<c:time-range start="not-a-date"/>',
            '<c:time-range start="20260615T220000Z"/><c:time-range end="20260616T220000Z"/>',
        ];
        foreach ($invalidRanges as $range) {
            $body = '<?xml version="1.0"?><c:calendar-query xmlns:c="urn:ietf:params:xml:ns:caldav" xmlns:d="DAV:"><d:prop><d:getetag/></d:prop><c:filter><c:comp-filter name="VCALENDAR"><c:comp-filter name="VEVENT">'.$range.'</c:comp-filter></c:comp-filter></c:filter></c:calendar-query>';
            $this->dav('REPORT', $calendarPath, $user, $token, $body, ['Depth' => '1'])->assertStatus(400);
        }
    }

    public function test_calendar_query_and_requests_avoid_unnecessary_serialization(): void
    {
        $serializer = new CountingCalendarSerializer;
        $this->app->instance(ICalendarSerializer::class, $serializer);
        [$user, $token, $connection, $first] = $this->fixture();
        $city = $connection->cities()->first();
        self::assertNotNull($city);
        $services = [$first];
        foreach (range(1, 5) as $offset) {
            $services[] = Service::factory()->createOne([
                'city_id' => $city->getKey(),
                'date' => CarbonImmutable::parse('2026-06-01 10:00:00', 'Europe/Berlin')->addMonths($offset)->utc(),
                'time' => '10:00',
                'title' => 'Termin '.$offset,
                'hidden' => false,
            ]);
        }
        $calendarPath = $this->calendarPath($connection);

        $serializer->resetCalls();
        $home = $this->dav(
            'PROPFIND',
            '/dav/calendars/'.$this->email($user).'/',
            $user,
            $token,
            '<d:propfind xmlns:d="DAV:"><d:prop><d:displayname/><d:resourcetype/></d:prop></d:propfind>',
            ['Depth' => '1'],
        );
        $home->assertStatus(207);
        self::assertSame(0, $serializer->callCount());

        $serializer->resetCalls();
        $calendar = $this->dav(
            'PROPFIND',
            $calendarPath,
            $user,
            $token,
            '<d:propfind xmlns:d="DAV:"><d:prop><d:displayname/></d:prop></d:propfind>',
            ['Depth' => '0'],
        );
        $calendar->assertStatus(207);
        self::assertSame(0, $serializer->callCount());

        $serializer->resetCalls();
        $query = $this->dav(
            'REPORT',
            $calendarPath,
            $user,
            $token,
            <<<'XML'
<?xml version="1.0"?>
<c:calendar-query xmlns:c="urn:ietf:params:xml:ns:caldav" xmlns:d="DAV:">
  <d:prop><d:getetag/></d:prop>
  <c:filter><c:comp-filter name="VCALENDAR"><c:comp-filter name="VEVENT"><c:time-range start="20260601T000000Z" end="20260630T235959Z"/></c:comp-filter></c:comp-filter></c:filter>
</c:calendar-query>
XML,
            ['Depth' => '1'],
        );
        $query->assertStatus(207);
        self::assertSame(1, $serializer->callCount());
        self::assertStringContainsString($this->objectUri($first), $this->responseContent($query));

        $serializer->resetCalls();
        $get = $this->dav('GET', $calendarPath.$this->objectUri($services[3]), $user, $token);
        $get->assertOk();
        self::assertSame(1, $serializer->callCount());

        $serializer->resetCalls();
        $multiget = $this->dav(
            'REPORT',
            $calendarPath,
            $user,
            $token,
            '<?xml version="1.0"?><c:calendar-multiget xmlns:c="urn:ietf:params:xml:ns:caldav" xmlns:d="DAV:"><d:prop><d:getetag/><c:calendar-data/></d:prop>'
                .'<d:href>'.$calendarPath.$this->objectUri($services[1]).'</d:href>'
                .'<d:href>'.$calendarPath.$this->objectUri($services[2]).'</d:href>'
                .'</c:calendar-multiget>',
            ['Depth' => '1'],
        );
        $multiget->assertStatus(207);
        self::assertSame(2, $serializer->callCount());
    }

    public function test_multiget_authorization_consistency_and_limits(): void
    {
        [$owner, $ownerToken, $ownerConnection, $ownerService] = $this->fixture('multiget@example.test');
        [$other, $otherToken, $otherConnection, $otherService] = $this->fixture('multiget-other@example.test');
        $ownerPath = $this->calendarPath($ownerConnection);
        $otherPath = $this->calendarPath($otherConnection);
        $ownerUri = $this->objectUri($ownerService);
        $otherUri = $this->objectUri($otherService);

        $get = $this->dav('GET', $ownerPath.$ownerUri, $owner, $ownerToken);
        $get->assertOk();
        $getBody = $this->responseContent($get);
        $getEtag = (string) $get->headers->get('ETag');

        $body = '<?xml version="1.0"?><c:calendar-multiget xmlns:c="urn:ietf:params:xml:ns:caldav" xmlns:d="DAV:">'
            .'<d:prop><d:getetag/><c:calendar-data/><d:getlastmodified/></d:prop>'
            .'<d:href>'.$ownerPath.$ownerUri.'</d:href>'
            .'<d:href>'.$ownerPath.$ownerUri.'</d:href>'
            .'<d:href>'.$otherPath.$otherUri.'</d:href>'
            .'<d:href>http://example.test'.$otherPath.$otherUri.'</d:href>'
            .'<d:href>'.$ownerPath.'../'.$otherPath.$otherUri.'</d:href>'
            .'<d:href>'.$ownerPath.'%2e%2e%2f'.$otherPath.$otherUri.'</d:href>'
            .'<d:href>'.$ownerPath.'unbekannt.ics</d:href>'
            .'</c:calendar-multiget>';
        $response = $this->dav('REPORT', $ownerPath, $owner, $ownerToken, $body, ['Depth' => '1']);
        $response->assertStatus(207);
        $xml = $this->xml($response);
        $xpath = $this->xpath($xml);
        $notFound = $xpath->query('//d:response[d:status="HTTP/1.1 404 Not Found"]');
        self::assertNotFalse($notFound);
        self::assertSame(5, $notFound->length);
        $etags = [];
        $etagNodes = $xpath->query('//d:response/d:propstat/d:prop/d:getetag');
        self::assertNotFalse($etagNodes);
        foreach ($etagNodes as $node) {
            self::assertInstanceOf(DOMElement::class, $node);
            $etags[] = trim($node->textContent);
        }
        self::assertSame([$getEtag, $getEtag], $etags);
        $calendarDataNodes = $xpath->query('//d:response/d:propstat/d:prop/c:calendar-data');
        self::assertNotFalse($calendarDataNodes);
        self::assertSame(2, $calendarDataNodes->length);
        foreach ($calendarDataNodes as $node) {
            self::assertInstanceOf(DOMElement::class, $node);
            self::assertSame($getBody, $node->textContent);
        }
        self::assertStringNotContainsString('App-Models-Service--'.$this->serviceId($otherService).'@', $xml);

        config(['caldav.max_multiget' => 2]);
        $tooMany = $this->dav(
            'REPORT',
            $ownerPath,
            $owner,
            $ownerToken,
            '<?xml version="1.0"?><c:calendar-multiget xmlns:c="urn:ietf:params:xml:ns:caldav" xmlns:d="DAV:"><d:prop><d:getetag/></d:prop>'
                .'<d:href>'.$ownerPath.$ownerUri.'</d:href>'
                .'<d:href>'.$ownerPath.$ownerUri.'</d:href>'
                .'<d:href>'.$ownerPath.$ownerUri.'</d:href>'
                .'</c:calendar-multiget>',
            ['Depth' => '1'],
        );
        $tooMany->assertStatus(413);
    }

    public function test_sync_tokens_are_scoped_expiring_and_react_to_filter_and_permission_changes(): void
    {
        config(['caldav.auth_rate_limit' => 100]);
        $cityA = City::factory()->createOne(['name' => 'Gemeinde A']);
        $cityB = City::factory()->createOne(['name' => 'Gemeinde B']);
        $user = User::factory()->createOne([
            'email' => 'sync-scope@example.test',
            'is_official_user' => true,
        ]);
        $user->cities()->attach([
            $cityA->id => ['permission' => 'r'],
            $cityB->id => ['permission' => 'r'],
        ]);
        $token = $user->createToken('CalDAV-Sync')->plainTextToken;
        $connection = CalendarConnection::factory()->createOne([
            'user_id' => $user->getKey(),
            'title' => 'Sync-Kalender',
            'include_hidden' => false,
            'include_alternate' => false,
            'include_vacations' => false,
            'include_rite_anniversaries' => false,
        ]);
        $connection->cities()->attach($cityA->id, ['connection_type' => CalendarConnection::CONNECTION_TYPE_ALL]);
        $hidden = Service::factory()->createOne([
            'city_id' => $cityA->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'time' => '10:00',
            'title' => 'Versteckter Termin',
            'hidden' => true,
        ]);
        $public = Service::factory()->createOne([
            'city_id' => $cityA->id,
            'date' => CarbonImmutable::parse('2026-06-08 10:00:00', 'Europe/Berlin')->utc(),
            'time' => '10:00',
            'title' => 'Öffentlicher Termin',
            'hidden' => false,
        ]);
        $connection = $connection->fresh();
        self::assertInstanceOf(CalendarConnection::class, $connection);
        $calendarPath = $this->calendarPath($connection);
        $syncBody = static fn (string $syncToken, string $extra = ''): string => <<<XML
<?xml version="1.0" encoding="utf-8"?>
<d:sync-collection xmlns:d="DAV:">
  <d:sync-token>{$syncToken}</d:sync-token>
  <d:sync-level>1</d:sync-level>
  {$extra}
  <d:prop><d:getetag/></d:prop>
</d:sync-collection>
XML;
        $initial = $this->dav('REPORT', $calendarPath, $user, $token, $syncBody(''), ['Depth' => '0']);
        $initial->assertStatus(207);
        $initialBody = $this->responseContent($initial);
        self::assertStringContainsString($this->objectUri($public), $initialBody);
        self::assertStringNotContainsString($this->objectUri($hidden), $initialBody);
        $initialToken = $this->xpathText($this->xpath($this->xml($initial)), '//d:sync-token');

        config(['caldav.sync_token_days' => 30]);
        $connection->update(['include_hidden' => true]);
        $connection = $connection->fresh();
        self::assertInstanceOf(CalendarConnection::class, $connection);

        $afterFilter = $this->dav('REPORT', $calendarPath, $user, $token, $syncBody($initialToken), ['Depth' => '0']);
        $afterFilter->assertStatus(207);
        $afterFilterBody = $this->responseContent($afterFilter);
        self::assertStringContainsString($this->objectUri($hidden), $afterFilterBody);
        $filterToken = $this->xpathText($this->xpath($this->xml($afterFilter)), '//d:sync-token');

        $user->cities()->detach($cityA->id);
        $afterPermission = $this->dav('REPORT', $calendarPath, $user, $token, $syncBody($filterToken), ['Depth' => '0']);
        $afterPermission->assertStatus(207);
        $afterPermissionBody = $this->responseContent($afterPermission);
        self::assertStringContainsString($this->objectUri($hidden), $afterPermissionBody);
        self::assertStringContainsString('HTTP/1.1 404 Not Found', $afterPermissionBody);
        $permissionToken = $this->xpathText($this->xpath($this->xml($afterPermission)), '//d:sync-token');

        $user->cities()->attach($cityA->id, ['permission' => 'r']);
        $afterRestore = $this->dav('REPORT', $calendarPath, $user, $token, $syncBody($permissionToken), ['Depth' => '0']);
        $afterRestore->assertStatus(207);
        self::assertStringContainsString($this->objectUri($hidden), $this->responseContent($afterRestore));
        $restoreToken = $this->xpathText($this->xpath($this->xml($afterRestore)), '//d:sync-token');

        $otherUser = User::factory()->createOne([
            'email' => 'sync-other@example.test',
            'is_official_user' => true,
        ]);
        $otherUser->cities()->attach($cityA->id, ['permission' => 'r']);
        $otherToken = $otherUser->createToken('Other')->plainTextToken;
        $otherConnection = CalendarConnection::factory()->createOne([
            'user_id' => $otherUser->getKey(),
            'title' => 'Anderer Sync-Kalender',
        ]);
        $otherConnection->cities()->attach($cityA->id, ['connection_type' => CalendarConnection::CONNECTION_TYPE_ALL]);
        $otherConnection = $otherConnection->fresh();
        self::assertInstanceOf(CalendarConnection::class, $otherConnection);

        $wrongUser = $this->dav(
            'REPORT',
            $this->calendarPath($otherConnection),
            $otherUser,
            $otherToken,
            $syncBody($restoreToken),
            ['Depth' => '0'],
        );
        $wrongUser->assertStatus(403);
        self::assertStringContainsString('valid-sync-token', $this->responseContent($wrongUser));

        $oldSabreToken = $this->dav(
            'REPORT',
            $calendarPath,
            $user,
            $token,
            $syncBody('http://sabre.io/ns/sync/1'),
            ['Depth' => '0'],
        );
        $oldSabreToken->assertStatus(403);
        self::assertStringContainsString('valid-sync-token', $this->responseContent($oldSabreToken));

        DB::table('calendar_dav_sync_snapshots')->update(['expires_at' => now()->subMinute()]);
        $expired = $this->dav('REPORT', $calendarPath, $user, $token, $syncBody($restoreToken), ['Depth' => '0']);
        $expired->assertStatus(403);
        self::assertStringContainsString('valid-sync-token', $this->responseContent($expired));

        $limitCity = $connection->cities()->first();
        self::assertNotNull($limitCity);
        foreach (range(1, 2) as $index) {
            Service::factory()->createOne([
                'city_id' => $limitCity->getKey(),
                'date' => CarbonImmutable::parse('2026-06-10 10:00:00', 'Europe/Berlin')->addDays($index)->utc(),
                'time' => '10:00',
                'title' => 'Limit-Termin '.$index,
                'hidden' => false,
            ]);
        }
        $limitedBody = $syncBody('', '<d:limit><d:nresults>1</d:nresults></d:limit>');
        $limited = $this->dav('REPORT', $calendarPath, $user, $token, $limitedBody, ['Depth' => '0']);
        $limited->assertStatus(507);
        self::assertStringContainsString('number-of-matches-within-limits', $this->responseContent($limited));
    }

    public function test_xml_security_complexity_limits_and_escaped_responses(): void
    {
        [$user, $token, $connection, $service] = $this->fixture('escape@example.test', 'Kalender <script> & "Test"');
        $calendarPath = $this->calendarPath($connection);

        $xxe = <<<'XML'
<?xml version="1.0"?>
<!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>
<d:propfind xmlns:d="DAV:"><d:prop><d:displayname>&xxe;</d:displayname></d:prop></d:propfind>
XML;
        $xxeResponse = $this->dav('PROPFIND', $calendarPath, $user, $token, $xxe, ['Depth' => '0']);
        $xxeResponse->assertStatus(400);
        self::assertStringNotContainsString('root:', $this->responseContent($xxeResponse));
        self::assertStringContainsString('<d:error', $this->responseContent($xxeResponse));

        $billionLaughs = <<<'XML'
<?xml version="1.0"?>
<!DOCTYPE lolz [
  <!ENTITY lol "lol">
  <!ENTITY lol2 "&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;">
]>
<d:propfind xmlns:d="DAV:"><d:prop><d:displayname>&lol2;</d:displayname></d:prop></d:propfind>
XML;
        $this->dav('PROPFIND', $calendarPath, $user, $token, $billionLaughs, ['Depth' => '0'])
            ->assertStatus(400);

        config(['caldav.max_xml_bytes' => 40]);
        $this->dav(
            'PROPFIND',
            $calendarPath,
            $user,
            $token,
            '<d:propfind xmlns:d="DAV:"><d:prop><d:displayname/></d:prop></d:propfind>',
            ['Depth' => '0'],
        )->assertStatus(413);
        config(['caldav.max_xml_bytes' => 262144]);

        config(['caldav.max_xml_nodes' => 3]);
        $this->dav(
            'PROPFIND',
            $calendarPath,
            $user,
            $token,
            '<d:propfind xmlns:d="DAV:"><d:prop><d:displayname/><d:resourcetype/></d:prop></d:propfind>',
            ['Depth' => '0'],
        )->assertStatus(413);
        config(['caldav.max_xml_nodes' => 2000]);

        config(['caldav.max_xml_depth' => 2]);
        $deep = '<d:propfind xmlns:d="DAV:"><d:prop><d:displayname/></d:prop></d:propfind>';
        $this->dav('PROPFIND', $calendarPath, $user, $token, $deep, ['Depth' => '0'])->assertStatus(413);
        config(['caldav.max_xml_depth' => 32]);

        $malformed = $this->dav('PROPFIND', $calendarPath, $user, $token, '<d:propfind', ['Depth' => '0']);
        $malformed->assertStatus(400);
        $malformedBody = $this->responseContent($malformed);
        self::assertStringStartsWith('<?xml', $malformedBody);
        self::assertStringNotContainsString('Stack trace', $malformedBody);
        self::assertStringNotContainsString('<html', $malformedBody);

        $escaped = $this->dav(
            'PROPFIND',
            $calendarPath,
            $user,
            $token,
            '<d:propfind xmlns:d="DAV:"><d:prop><d:displayname/></d:prop></d:propfind>',
            ['Depth' => '0'],
        );
        $escaped->assertStatus(207);
        $escapedBody = $this->responseContent($escaped);
        self::assertStringNotContainsString('<script>', $escapedBody);
        self::assertStringContainsString('&lt;script&gt;', $escapedBody);
        $escapedXpath = $this->xpath($this->xml($escaped));
        self::assertSame('Kalender <script> & "Test"', $this->xpathText($escapedXpath, '//d:response/d:propstat/d:prop/d:displayname'));

        $unknownNamespace = $this->dav(
            'PROPFIND',
            $calendarPath,
            $user,
            $token,
            '<d:propfind xmlns:d="DAV:" xmlns:x="urn:example:custom"><d:prop><x:custom/></d:prop></d:propfind>',
            ['Depth' => '0'],
        );
        $unknownNamespace->assertStatus(207);
        $unknownXpath = $this->xpath($this->xml($unknownNamespace));
        $unknownNodes = $unknownXpath->query('//d:response/d:propstat[d:status="HTTP/1.1 404 Not Found"]/d:prop/x:custom');
        self::assertNotFalse($unknownNodes);
        self::assertSame(1, $unknownNodes->length);
        self::assertSame('', $this->xpathText($unknownXpath, '//d:response/d:propstat[d:status="HTTP/1.1 404 Not Found"]/d:prop/x:custom'));
        self::assertNotNull($service->getKey());
    }

    public function test_legacy_titles_slugs_uids_and_old_tokens_stay_compatible_without_duplicate_calendars(): void
    {
        $city = City::factory()->createOne(['name' => 'Bestandsgemeinde']);
        $user = User::factory()->createOne([
            'email' => 'legacy-caldav@example.test',
            'is_official_user' => true,
        ]);
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $token = $user->createToken('CalDAV-Legacy')->plainTextToken;
        $definition = CalendarDefinition::query()->create([
            'owner_id' => $user->getKey(),
            'slug' => 'altkalender',
            'title' => 'Altkalender',
            'filters' => [
                'cities' => [
                    ['city_id' => $city->id, 'connection_type' => CalendarConnection::CONNECTION_TYPE_ALL],
                ],
                'include_hidden' => true,
                'include_alternate' => false,
                'include_vacations' => false,
                'include_rite_anniversaries' => false,
            ],
        ]);
        $connection = CalendarConnection::factory()->createOne([
            'user_id' => $user->getKey(),
            'calendar_definition_id' => $definition->getKey(),
            'title' => 'Altkalender',
        ]);
        $connection->cities()->attach($city->id, ['connection_type' => CalendarConnection::CONNECTION_TYPE_ALL]);
        $service = Service::factory()->createOne([
            'city_id' => $city->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'time' => '10:00',
            'title' => 'Bestandsgottesdienst',
            'hidden' => false,
        ]);
        $definition->update(['title' => 'Neuer Titel']);
        $connection->update(['title' => 'Neuer Titel']);
        $connection = $connection->fresh();
        self::assertInstanceOf(CalendarConnection::class, $connection);
        $oldPath = '/dav/calendars/'.$this->email($user).'/altkalender/';

        $home = $this->dav(
            'PROPFIND',
            '/dav/calendars/'.$this->email($user).'/',
            $user,
            $token,
            '<d:propfind xmlns:d="DAV:"><d:prop><d:resourcetype/><d:displayname/></d:prop></d:propfind>',
            ['Depth' => '1'],
        );
        $home->assertStatus(207);
        $homeBody = $this->responseContent($home);
        self::assertStringContainsString($oldPath, $homeBody);
        self::assertStringNotContainsString('/neuer-titel/', $homeBody);
        self::assertSame(2, $this->xpathCount($this->xpath($this->xml($home)), '//d:response/d:href'));

        $this->dav('PROPFIND', '/dav/calendars/'.$this->email($user).'/neuer-titel/', $user, $token, '', ['Depth' => '0'])
            ->assertNotFound();
        $legacyObjectUri = 'App-Models-Service--'.$this->serviceId($service).'.ics';
        $get = $this->dav('GET', $oldPath.$legacyObjectUri, $user, $token);
        $get->assertOk();
        self::assertStringContainsString('UID:App-Models-Service--'.$this->serviceId($service).'@', $this->responseContent($get));
        self::assertStringContainsString('SUMMARY:Bestandsgottesdienst', $this->responseContent($get));
        self::assertSame($oldPath, parse_url((string) $connection->uri, PHP_URL_PATH));

        $noDefinition = CalendarConnection::factory()->createOne([
            'user_id' => $user->getKey(),
            'title' => 'Titel nur ohne Definition',
            'include_hidden' => true,
        ]);
        $noDefinition->cities()->attach($city->id, ['connection_type' => CalendarConnection::CONNECTION_TYPE_ALL]);
        $fallback = $this->dav(
            'PROPFIND',
            '/dav/calendars/'.$this->email($user).'/titel-nur-ohne-definition/',
            $user,
            $token,
            '<d:propfind xmlns:d="DAV:"><d:prop><d:resourcetype/></d:prop></d:propfind>',
            ['Depth' => '0'],
        );
        $fallback->assertStatus(207);
    }

    public function test_get_head_conditional_precedence_and_report_property_modes(): void
    {
        [$user, $token, $connection, $service] = $this->fixture();
        $calendarPath = $this->calendarPath($connection);
        $objectPath = $calendarPath.$this->objectUri($service);

        $get = $this->dav('GET', $objectPath, $user, $token);
        $get->assertOk();
        $body = $this->responseContent($get);
        $etag = (string) $get->headers->get('ETag');
        $lastModified = (string) $get->headers->get('Last-Modified');
        $cacheControl = (string) $get->headers->get('Cache-Control');
        $contentLength = (string) $get->headers->get('Content-Length');
        self::assertNotSame('', $etag);
        self::assertSame((string) strlen($body), $contentLength);
        self::assertStringContainsString('private', $cacheControl);
        self::assertStringContainsString('no-cache', $cacheControl);

        $head = $this->dav('HEAD', $objectPath, $user, $token);
        $head->assertOk();
        self::assertSame('', $this->responseContent($head));
        self::assertSame($etag, (string) $head->headers->get('ETag'));
        self::assertSame($lastModified, (string) $head->headers->get('Last-Modified'));
        self::assertSame($contentLength, (string) $head->headers->get('Content-Length'));
        self::assertSame($cacheControl, (string) $head->headers->get('Cache-Control'));

        $weakMatch = $this->dav('GET', $objectPath, $user, $token, '', [
            'If-None-Match' => 'W/'.$etag.', "other"',
        ]);
        $weakMatch->assertStatus(304);
        self::assertSame('', $this->responseContent($weakMatch));
        self::assertSame($etag, (string) $weakMatch->headers->get('ETag'));
        self::assertSame($cacheControl, (string) $weakMatch->headers->get('Cache-Control'));
        $this->dav('GET', $objectPath, $user, $token, '', ['If-None-Match' => '*'])->assertStatus(304);

        $future = gmdate('D, d M Y H:i:s', time() + 3600).' GMT';
        $this->dav('GET', $objectPath, $user, $token, '', ['If-Modified-Since' => $future])
            ->assertStatus(304);
        $nonMatchingWithFutureSince = $this->dav('GET', $objectPath, $user, $token, '', [
            'If-None-Match' => '"nicht-passend"',
            'If-Modified-Since' => $future,
        ]);
        $nonMatchingWithFutureSince->assertOk();
        self::assertSame($body, $this->responseContent($nonMatchingWithFutureSince));
        $this->dav('GET', $objectPath, $user, $token, '', [
            'If-Modified-Since' => 'Thu, 01 Jan 1970 00:00:00 GMT',
        ])->assertOk();

        $queryAllprop = <<<'XML'
<?xml version="1.0"?>
<c:calendar-query xmlns:c="urn:ietf:params:xml:ns:caldav" xmlns:d="DAV:">
  <d:allprop/>
  <c:filter><c:comp-filter name="VCALENDAR"/></c:filter>
</c:calendar-query>
XML;
        $reportAllprop = $this->dav('REPORT', $calendarPath, $user, $token, $queryAllprop, ['Depth' => '1']);
        $reportAllprop->assertStatus(207);
        $reportAllpropBody = $this->responseContent($reportAllprop);
        self::assertStringContainsString('getetag', $reportAllpropBody);
        self::assertStringNotContainsString('calendar-data', $reportAllpropBody);

        $queryPropname = <<<'XML'
<?xml version="1.0"?>
<c:calendar-query xmlns:c="urn:ietf:params:xml:ns:caldav" xmlns:d="DAV:">
  <d:propname/>
  <c:filter><c:comp-filter name="VCALENDAR"/></c:filter>
</c:calendar-query>
XML;
        $reportPropname = $this->dav('REPORT', $calendarPath, $user, $token, $queryPropname, ['Depth' => '1']);
        $reportPropname->assertStatus(207);
        $propnameXpath = $this->xpath($this->xml($reportPropname));
        self::assertSame('', $this->xpathText($propnameXpath, '//d:response/d:propstat/d:prop/d:getetag'));
        self::assertStringNotContainsString('BEGIN:VCALENDAR', $this->responseContent($reportPropname));
    }

    public function test_sabre_dav_is_removed_and_caldav_uses_no_direct_sapi_output(): void
    {
        $composerRaw = file_get_contents(base_path('composer.json'));
        $lockRaw = file_get_contents(base_path('composer.lock'));
        self::assertIsString($composerRaw);
        self::assertIsString($lockRaw);
        /** @var array{require?: array<string, string>} $composer */
        $composer = json_decode($composerRaw, true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('sabre/vobject', $composer['require'] ?? []);
        self::assertArrayNotHasKey('sabre/dav', $composer['require'] ?? []);
        /** @var array{packages?: list<array{name?: string}>, 'packages-dev'?: list<array{name?: string}>} $lock */
        $lock = json_decode($lockRaw, true, 512, JSON_THROW_ON_ERROR);
        $packageNames = [];
        foreach (array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []) as $package) {
            if (isset($package['name']) && is_string($package['name'])) {
                $packageNames[] = $package['name'];
            }
        }
        self::assertContains('sabre/vobject', $packageNames);
        self::assertNotContains('sabre/dav', $packageNames);

        $files = [
            ...glob(app_path('CalDAV/*/*.php')) ?: [],
            app_path('Http/Controllers/CalDAV/CalDavController.php'),
            app_path('Http/Middleware/AuthenticateDavApiToken.php'),
            base_path('routes/web/DAV.php'),
        ];
        $violations = [];
        foreach ($files as $file) {
            $source = file_get_contents($file);
            self::assertIsString($source);
            self::assertStringNotContainsString('Sabre\\DAV', $source, $file);
            $tokens = token_get_all($source);
            $previousSignificant = null;
            foreach ($tokens as $token) {
                if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                if (is_array($token)) {
                    if (in_array($token[0], [T_ECHO, T_PRINT, T_EXIT], true)) {
                        $violations[] = $file.' verwendet direkte SAPI-Ausgabe: '.$token[1];
                    }
                    if ($token[0] === T_STRING && in_array(strtolower($token[1]), ['header', 'setcookie', 'http_response_code'], true)
                        && ! is_array($previousSignificant)
                        || (is_array($previousSignificant) && ! in_array($previousSignificant[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true) && $token[0] === T_STRING && in_array(strtolower($token[1]), ['header', 'setcookie', 'http_response_code'], true))) {
                        $violations[] = $file.' ruft eine direkte SAPI-Funktion auf: '.$token[1];
                    }
                    if ($token[0] === T_VARIABLE && in_array($token[1], ['$_GET', '$_POST', '$_SERVER', '$_REQUEST', '$_COOKIE'], true)) {
                        $violations[] = $file.' liest eine PHP-Superglobale: '.$token[1];
                    }
                }
                $previousSignificant = $token;
            }
        }
        self::assertSame([], $violations);
    }

    /**
     * Erstellt ein vollständiges Kalender-Testkonto.
     *
     * @return array{0: User, 1: string, 2: CalendarConnection, 3: Service}
     */
    private function fixture(string $email = 'protocol@example.test', string $title = 'Protokollkalender'): array
    {
        $city = City::factory()->createOne(['name' => 'Gemeinde '.$email]);
        $user = User::factory()->createOne([
            'email' => $email,
            'is_official_user' => true,
        ]);
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $token = $user->createToken('CalDAV-Protokoll')->plainTextToken;
        $connection = CalendarConnection::factory()->createOne([
            'user_id' => $user->getKey(),
            'title' => $title,
            'include_hidden' => false,
            'include_alternate' => false,
            'include_vacations' => false,
            'include_rite_anniversaries' => false,
        ]);
        $connection->cities()->attach($city->id, ['connection_type' => CalendarConnection::CONNECTION_TYPE_ALL]);
        $service = Service::factory()->createOne([
            'city_id' => $city->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'time' => '10:00',
            'title' => 'Protokollgottesdienst',
            'hidden' => false,
        ]);
        $fresh = $connection->fresh();
        self::assertInstanceOf(CalendarConnection::class, $fresh);

        return [$user, $token, $fresh, $service];
    }

    /**
     * Liefert die E-Mail-Adresse eines Kontos.
     */
    private function email(User $user): string
    {
        $email = $user->email;
        self::assertIsString($email);

        return $email;
    }

    /**
     * Liefert den Pfad der Kalender-Collection.
     */
    private function calendarPath(CalendarConnection $connection): string
    {
        $path = parse_url((string) $connection->uri, PHP_URL_PATH);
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
     * Liefert die Kennung eines Testgottesdiensts.
     */
    private function serviceId(Service $service): int
    {
        $id = $service->getKey();
        self::assertIsInt($id);

        return $id;
    }

    /**
     * Sendet eine DAV-Anfrage mit optionaler Basic-Authentifizierung.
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
            $headers['Authorization'] = 'Basic '.base64_encode($this->email($user).':'.$token);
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
     * Liest den Antworttext als XML-Dokument.
     *
     * @param  TestResponse<Response>  $response  Antwort.
     */
    private function xml(TestResponse $response): string
    {
        return $this->responseContent($response);
    }

    /**
     * Liest den Antworttext als Zeichenkette.
     *
     * @param  TestResponse<Response>  $response  Antwort.
     */
    private function responseContent(TestResponse $response): string
    {
        $content = $response->getContent();
        self::assertIsString($content);

        return $content;
    }

    /**
     * Erstellt einen namespacekundigen XPath-Kontext.
     */
    private function xpath(string $xml): DOMXPath
    {
        $document = new DOMDocument;
        self::assertTrue($document->loadXML($xml), 'Antwort muss wohlgeformtes XML sein: '.$xml);
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('d', 'DAV:');
        $xpath->registerNamespace('c', 'urn:ietf:params:xml:ns:caldav');
        $xpath->registerNamespace('cs', 'http://calendarserver.org/ns/');
        $xpath->registerNamespace('x', 'urn:example:custom');

        return $xpath;
    }

    /**
     * Zählt die Treffer eines XPath-Ausdrucks.
     */
    private function xpathCount(DOMXPath $xpath, string $expression): int
    {
        $nodes = $xpath->query($expression);
        self::assertNotFalse($nodes);

        return $nodes->length;
    }

    /**
     * Liest den ersten XPath-Text aus einem Kontext.
     */
    private function xpathText(DOMXPath $xpath, string $expression): string
    {
        $nodes = $xpath->query($expression);
        self::assertNotFalse($nodes, 'Ungültiger XPath: '.$expression);
        $node = $nodes->item(0);
        if ($node instanceof DOMElement) {
            return trim($node->textContent);
        }

        return $node !== null ? trim($node->nodeValue ?? '') : '';
    }
}

/**
 * Zählender Serializer für Performancetests der CalDAV-Projektion.
 */
final class CountingCalendarSerializer extends ICalendarSerializer
{
    private int $serializeCalls = 0;

    /**
     * Setzt den Aufrufzähler zurück.
     */
    public function resetCalls(): void
    {
        $this->serializeCalls = 0;
    }

    /**
     * Liefert die Anzahl der Serialisierungsaufrufe.
     */
    public function callCount(): int
    {
        return $this->serializeCalls;
    }

    /**
     * Serialisiert ein Kalenderobjekt und zählt den Aufruf.
     */
    public function serializeEntryWithUid(
        CalendarEntryData $data,
        string $uid,
        ?CarbonInterface $createdAt = null,
        ?CarbonInterface $updatedAt = null,
        int $revision = 1,
    ): string {
        $this->serializeCalls++;

        return parent::serializeEntryWithUid($data, $uid, $createdAt, $updatedAt, $revision);
    }
}
