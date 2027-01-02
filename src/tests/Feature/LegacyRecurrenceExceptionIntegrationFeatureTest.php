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

use App\CalDAV\Data\CalendarObjectData;
use App\CalDAV\Services\CalDavObjectService;
use App\Calendar\Data\RecurrenceOccurrence;
use App\Calendar\Exports\IcsFeedService;
use App\Calendar\Services\HolidayDataImportService;
use App\Calendar\Services\LegacyRecurrenceExceptionBackfillService;
use App\Calendar\Services\RecurrenceExceptionService;
use App\Calendar\Services\RecurrenceMaterializationService;
use App\Calendar\Services\RecurrenceService;
use App\Models\Calendar\CalendarEntry;
use App\Models\Calendar\CalendarHolidayCoverage;
use App\Models\Calendar\External\CalendarConnection;
use App\Models\Calendar\Occurence;
use App\Models\Calendar\SchoolHolidayPeriod;
use App\Models\Calendar\ServiceRecurrenceException;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Prüft rekonstruierte Alt-Absagen im Zusammenspiel mit Serien, Projektion und Exporten.
 */
final class LegacyRecurrenceExceptionIntegrationFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        foreach (range(2024, 2033) as $year) {
            Storage::put("liturgy/{$year}.json", '{"Tage":[]}');
        }
        Storage::put('liturgy/.json', '{"Tage":[]}');
        config(['calendar.vacation_state' => 'BW']);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-02 12:00:00', 'Europe/Berlin'));
        Carbon::setTestNow(CarbonImmutable::parse('2027-01-02 12:00:00', 'Europe/Berlin'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Prüft idempotente Rekonstruktion, Sync, Ferienupdate, Projektion sowie ICS und CalDAV.
     */
    public function test_reconstructed_cancel_survives_sync_rebuild_holidays_and_reaches_exports(): void
    {
        $city = City::factory()->createOne(['name' => 'Migrationsstadt']);
        $user = User::factory()->createOne([
            'email' => 'migration@example.test',
            'is_official_user' => true,
            'first_name' => 'Mina',
            'last_name' => 'Migration',
        ]);
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $connection = CalendarConnection::factory()->createOne([
            'user_id' => $user->getKey(),
            'title' => 'Migrationskalender',
            'include_hidden' => true,
            'include_alternate' => false,
            'include_vacations' => false,
            'include_rite_anniversaries' => false,
        ]);
        $connection->cities()->attach($city->id, ['connection_type' => CalendarConnection::CONNECTION_TYPE_ALL]);
        $service = Service::factory()->createOne([
            'city_id' => $city->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'end' => CarbonImmutable::parse('2026-06-07 11:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;COUNT=4',
            'title' => 'Alt-Serie',
            'hidden' => false,
            'event_class' => 'service',
        ]);
        $serviceId = $service->id;
        self::assertSame(4, Occurence::query()->where('service_id', $serviceId)->count());
        DB::table('occurences')
            ->where('service_id', $serviceId)
            ->where('start', '2026-06-21 08:00:00')
            ->delete();
        self::assertSame(3, Occurence::query()->where('service_id', $serviceId)->count());

        $summary = app(LegacyRecurrenceExceptionBackfillService::class)->backfill();
        self::assertSame(1, $summary['created']);
        self::assertDatabaseHas('service_recurrence_exceptions', [
            'service_id' => $serviceId,
            'original_starts_at' => '2026-06-21 08:00:00',
            'original_ends_at' => '2026-06-21 09:00:00',
            'kind' => ServiceRecurrenceException::KIND_CANCEL,
            'note' => LegacyRecurrenceExceptionBackfillService::NOTE,
        ]);
        $second = app(LegacyRecurrenceExceptionBackfillService::class)->backfill();
        self::assertSame(0, $second['created']);
        self::assertSame(1, ServiceRecurrenceException::query()->where('service_id', $serviceId)->count());

        $expansion = app(RecurrenceService::class)->expand($service->fresh() ?? $service);
        self::assertCount(3, $expansion->occurrences);
        self::assertContains('20260621T100000', $expansion->excludedRecurrenceIds);
        self::assertNotContains('20260621T100000', array_map(
            static fn (RecurrenceOccurrence $occurrence): string => $occurrence->recurrenceId,
            $expansion->occurrences,
        ));

        self::assertSame(3, app(RecurrenceMaterializationService::class)->sync($service->fresh() ?? $service));
        $service->update(['title' => 'Alt-Serie geändert']);
        self::assertSame(0, Artisan::call('calendar:recurrence:refresh'));
        self::assertSame(3, Occurence::query()->where('service_id', $serviceId)->count());
        self::assertDatabaseMissing('occurences', [
            'service_id' => $serviceId,
            'start' => '2026-06-21 08:00:00',
        ]);

        $service->update([
            'exclude_school_holidays' => true,
            'school_holiday_state' => 'BW',
        ]);
        app(HolidayDataImportService::class)->import([
            'source' => 'test',
            'states' => [
                'BW' => [
                    2026 => [
                        'school' => [
                            ['name' => 'Sommerferien', 'starts_on' => '2026-06-27', 'ends_on' => '2026-06-29'],
                        ],
                    ],
                ],
            ],
        ]);
        app(RecurrenceMaterializationService::class)->syncAll();
        self::assertSame(2, Occurence::query()->where('service_id', $serviceId)->count());
        self::assertDatabaseMissing('occurences', [
            'service_id' => $serviceId,
            'start' => '2026-06-21 08:00:00',
        ]);
        self::assertDatabaseMissing('occurences', [
            'service_id' => $serviceId,
            'start' => '2026-06-28 08:00:00',
        ]);
        $afterHoliday = app(LegacyRecurrenceExceptionBackfillService::class)->backfill();
        self::assertSame(0, $afterHoliday['created']);
        self::assertSame(1, ServiceRecurrenceException::query()->where('service_id', $serviceId)->count());
        self::assertSame(2, Occurence::query()->where('service_id', $serviceId)->count());

        self::assertSame(0, Artisan::call('calendar:rebuild', ['--type' => 'service']));
        $main = CalendarEntry::query()
            ->where('source_type', 'service')
            ->where('source_id', (string) $serviceId)
            ->where('source_key', '')
            ->firstOrFail();
        $exdates = $main->metadata['exdates'] ?? null;
        self::assertIsArray($exdates);
        self::assertContains('20260621T100000', $exdates);
        self::assertContains('20260628T100000', $exdates);

        $feed = app(IcsFeedService::class)->render([$main]);
        self::assertStringContainsString('EXDATE:20260621T080000Z', $feed->content);
        self::assertStringContainsString('EXDATE:20260628T080000Z', $feed->content);
        self::assertSame(1, substr_count($feed->content, 'BEGIN:VEVENT'));

        $objects = app(CalDavObjectService::class)->objectsFor($user->fresh() ?? $user, $connection->fresh() ?? $connection);
        $matching = array_values(array_filter(
            $objects,
            static fn (CalendarObjectData $object): bool => str_contains($object->calendarData, 'SUMMARY:Alt-Serie geändert')
        ));
        self::assertCount(1, $matching);
        self::assertStringContainsString('RRULE:FREQ=WEEKLY;COUNT=4', $matching[0]->calendarData);
        self::assertStringContainsString('EXDATE:20260621T080000Z', $matching[0]->calendarData);
        self::assertStringContainsString('EXDATE:20260628T080000Z', $matching[0]->calendarData);
        self::assertSame(1, substr_count($matching[0]->calendarData, 'BEGIN:VEVENT'));
    }

    /**
     * Prüft, dass neue Ferienausschlüsse und bestehende Ausnahmen nicht als Alt-Ausschluss gelten.
     */
    public function test_holiday_exclusions_and_existing_exceptions_are_not_reinterpreted(): void
    {
        CalendarHolidayCoverage::query()->create([
            'state' => 'BW',
            'year' => 2026,
            'kind' => 'school',
            'source' => 'test',
        ]);
        SchoolHolidayPeriod::query()->create([
            'state' => 'BW',
            'name' => 'Pfingstferien',
            'starts_on' => '2026-06-13',
            'ends_on' => '2026-06-15',
            'source' => 'test',
        ]);
        $holidayService = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'end' => CarbonImmutable::parse('2026-06-07 11:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;COUNT=4',
            'exclude_school_holidays' => true,
            'school_holiday_state' => 'BW',
        ]);
        self::assertSame(3, Occurence::query()->where('service_id', $holidayService->id)->count());
        $firstSummary = app(LegacyRecurrenceExceptionBackfillService::class)->backfill();
        self::assertSame(0, $firstSummary['created']);
        self::assertSame(0, ServiceRecurrenceException::query()->where('service_id', $holidayService->id)->count());

        $cancelService = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'end' => CarbonImmutable::parse('2026-06-07 11:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;COUNT=4',
        ]);
        $exceptions = app(RecurrenceExceptionService::class);
        $exceptions->cancelOccurrence(
            $cancelService,
            CarbonImmutable::parse('2026-06-14 10:00:00', 'Europe/Berlin')->utc(),
            CarbonImmutable::parse('2026-06-14 11:00:00', 'Europe/Berlin')->utc(),
            'Benutzerabsage',
        );
        $moveService = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'end' => CarbonImmutable::parse('2026-06-07 11:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
        ]);
        $exceptions->moveOccurrence(
            $moveService,
            CarbonImmutable::parse('2026-06-14 10:00:00', 'Europe/Berlin')->utc(),
            CarbonImmutable::parse('2026-06-15 15:00:00', 'Europe/Berlin')->utc(),
            CarbonImmutable::parse('2026-06-15 16:00:00', 'Europe/Berlin')->utc(),
            'Benutzerverschiebung',
        );

        $secondSummary = app(LegacyRecurrenceExceptionBackfillService::class)->backfill();
        self::assertSame(0, $secondSummary['created']);
        self::assertGreaterThanOrEqual(1, $secondSummary['existing']);
        self::assertSame(1, ServiceRecurrenceException::query()->where('service_id', $cancelService->id)->count());
        self::assertDatabaseHas('service_recurrence_exceptions', [
            'service_id' => $cancelService->id,
            'kind' => ServiceRecurrenceException::KIND_CANCEL,
            'note' => 'Benutzerabsage',
        ]);
        self::assertSame(1, ServiceRecurrenceException::query()->where('service_id', $moveService->id)->count());
        self::assertDatabaseHas('service_recurrence_exceptions', [
            'service_id' => $moveService->id,
            'kind' => ServiceRecurrenceException::KIND_MOVE,
            'note' => 'Benutzerverschiebung',
        ]);
        self::assertSame(3, Occurence::query()->where('service_id', $moveService->id)->count());
    }

    /**
     * Prüft, dass ein nicht abgesagter Einzeltermin weiterhin in ICS und CalDAV exportiert wird.
     */
    public function test_uncancelled_single_service_is_exported_in_ics_and_caldav(): void
    {
        ['city' => $city, 'user' => $user, 'connection' => $connection, 'token' => $token] = $this->createExportContext('single-visible');
        $service = $this->createSingleService($city, 'Sichtbarer Einzeltermin');
        $serviceId = $service->getKey();
        self::assertIsInt($serviceId);

        self::assertSame(1, Occurence::query()->where('service_id', $serviceId)->count());
        self::assertNotNull($this->mainCalendarEntry($serviceId));
        $ics = $this->icsExportContent($user, $token, $city);
        self::assertStringContainsString('SUMMARY:Sichtbarer Einzeltermin', $ics);
        self::assertSame(1, substr_count($ics, 'BEGIN:VEVENT'));
        $caldav = $this->caldavExportContents($user, $connection);
        self::assertTrue($this->contentsContain($caldav, 'SUMMARY:Sichtbarer Einzeltermin'));
        self::assertSame(1, $this->veventCount($caldav));
    }

    /**
     * Prüft rekonstruierte Absage, Wiederherstellung und erneute Absage eines Einzeltermins.
     */
    public function test_legacy_cancelled_single_service_is_removed_and_restored_consistently(): void
    {
        ['city' => $city, 'user' => $user, 'connection' => $connection, 'token' => $token] = $this->createExportContext('single-legacy');
        $service = $this->createSingleService($city, 'Gelöschter Einzeltermin');
        $serviceId = $service->getKey();
        self::assertIsInt($serviceId);
        self::assertSame(1, Occurence::query()->where('service_id', $serviceId)->count());
        self::assertNotNull($this->mainCalendarEntry($serviceId));

        DB::table('occurences')->where('service_id', $serviceId)->delete();
        $summary = app(LegacyRecurrenceExceptionBackfillService::class)->backfill();
        self::assertSame(1, $summary['created']);
        self::assertDatabaseHas('service_recurrence_exceptions', [
            'service_id' => $serviceId,
            'original_starts_at' => '2026-06-07 08:00:00',
            'original_ends_at' => '2026-06-07 09:00:00',
            'kind' => ServiceRecurrenceException::KIND_CANCEL,
            'note' => LegacyRecurrenceExceptionBackfillService::NOTE,
        ]);
        self::assertSame(0, app(RecurrenceMaterializationService::class)->sync($service->fresh() ?? $service));
        self::assertSame(0, Artisan::call('calendar:rebuild', ['--type' => 'service']));
        self::assertNull($this->mainCalendarEntry($serviceId));
        $ics = $this->icsExportContent($user, $token, $city);
        self::assertStringNotContainsString('Gelöschter Einzeltermin', $ics);
        self::assertSame(0, substr_count($ics, 'BEGIN:VEVENT'));
        $caldav = $this->caldavExportContents($user, $connection);
        self::assertFalse($this->contentsContain($caldav, 'Gelöschter Einzeltermin'));
        self::assertSame(0, $this->veventCount($caldav));

        $exception = ServiceRecurrenceException::query()
            ->where('service_id', $serviceId)
            ->where('kind', ServiceRecurrenceException::KIND_CANCEL)
            ->firstOrFail();
        $exception->delete();
        self::assertSame(1, Occurence::query()->where('service_id', $serviceId)->count());
        self::assertNotNull($this->mainCalendarEntry($serviceId));
        $ics = $this->icsExportContent($user, $token, $city);
        self::assertStringContainsString('SUMMARY:Gelöschter Einzeltermin', $ics);
        self::assertSame(1, substr_count($ics, 'BEGIN:VEVENT'));
        $caldav = $this->caldavExportContents($user, $connection);
        self::assertTrue($this->contentsContain($caldav, 'SUMMARY:Gelöschter Einzeltermin'));
        self::assertSame(1, $this->veventCount($caldav));

        $occurrence = Occurence::query()->where('service_id', $serviceId)->firstOrFail();
        $recreated = app(RecurrenceExceptionService::class)
            ->cancelMaterializedOccurrence($service->fresh() ?? $service, $occurrence);
        self::assertInstanceOf(ServiceRecurrenceException::class, $recreated);
        self::assertSame(0, Occurence::query()->where('service_id', $serviceId)->count());
        self::assertNull($this->mainCalendarEntry($serviceId));
        $ics = $this->icsExportContent($user, $token, $city);
        self::assertStringNotContainsString('Gelöschter Einzeltermin', $ics);
        self::assertSame(0, substr_count($ics, 'BEGIN:VEVENT'));
        $caldav = $this->caldavExportContents($user, $connection);
        self::assertFalse($this->contentsContain($caldav, 'Gelöschter Einzeltermin'));
        self::assertSame(0, $this->veventCount($caldav));
    }

    /**
     * Prüft das aktuelle Löschen eines Einzeltermins über Web- und API-Controller bis zum Export.
     */
    public function test_current_single_service_delete_via_web_and_api_removes_projection_and_exports(): void
    {
        ['city' => $city, 'user' => $user, 'connection' => $connection, 'token' => $token] = $this->createExportContext('single-controller');
        $webService = $this->createSingleService($city, 'Web-Einzeltermin');
        $webServiceId = $webService->getKey();
        self::assertIsInt($webServiceId);
        $webService->participants()->attach($user->getKey(), ['category' => 'P']);
        $webOccurrence = Occurence::query()->where('service_id', $webServiceId)->firstOrFail();
        $this->actingAs($user)
            ->delete(route('occurence.destroy', $webOccurrence))
            ->assertRedirect();

        self::assertDatabaseHas('service_recurrence_exceptions', [
            'service_id' => $webServiceId,
            'kind' => ServiceRecurrenceException::KIND_CANCEL,
        ]);
        self::assertSame(0, Occurence::query()->where('service_id', $webServiceId)->count());
        self::assertNull($this->mainCalendarEntry($webServiceId));
        $ics = $this->icsExportContent($user, $token, $city);
        self::assertStringNotContainsString('Web-Einzeltermin', $ics);
        self::assertSame(0, substr_count($ics, 'BEGIN:VEVENT'));
        $caldav = $this->caldavExportContents($user, $connection);
        self::assertFalse($this->contentsContain($caldav, 'Web-Einzeltermin'));
        self::assertSame(0, $this->veventCount($caldav));

        $apiService = $this->createSingleService($city, 'API-Einzeltermin', '2026-06-08 10:00:00');
        $apiServiceId = $apiService->getKey();
        self::assertIsInt($apiServiceId);
        $apiService->participants()->attach($user->getKey(), ['category' => 'P']);
        $apiOccurrence = Occurence::query()->where('service_id', $apiServiceId)->firstOrFail();
        $this->actingAs($user, 'api')
            ->deleteJson(route('api.occurence.destroy', $apiOccurrence))
            ->assertOk();

        self::assertDatabaseHas('service_recurrence_exceptions', [
            'service_id' => $apiServiceId,
            'kind' => ServiceRecurrenceException::KIND_CANCEL,
        ]);
        self::assertSame(0, Occurence::query()->where('service_id', $apiServiceId)->count());
        self::assertNull($this->mainCalendarEntry($apiServiceId));
        $ics = $this->icsExportContent($user, $token, $city);
        self::assertStringNotContainsString('API-Einzeltermin', $ics);
        self::assertSame(0, substr_count($ics, 'BEGIN:VEVENT'));
        $caldav = $this->caldavExportContents($user, $connection);
        self::assertFalse($this->contentsContain($caldav, 'API-Einzeltermin'));
        self::assertSame(0, $this->veventCount($caldav));
    }

    /**
     * Legt Stadt, Exportbenutzer, Kalenderverbindung und ICS-Token für Einzelterminprüfungen an.
     *
     * @return array{city: City, user: User, connection: CalendarConnection, token: string}
     */
    private function createExportContext(string $suffix): array
    {
        $city = City::factory()->createOne(['name' => 'Exportstadt '.$suffix]);
        $user = User::factory()->createOne([
            'email' => 'export-'.$suffix.'@example.test',
            'is_official_user' => true,
            'first_name' => 'Eva',
            'last_name' => 'Export',
        ]);
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $connection = CalendarConnection::factory()->createOne([
            'user_id' => $user->getKey(),
            'title' => 'Exportkalender '.$suffix,
            'include_hidden' => true,
            'include_alternate' => false,
            'include_vacations' => false,
            'include_rite_anniversaries' => false,
        ]);
        $connection->cities()->attach($city->id, ['connection_type' => CalendarConnection::CONNECTION_TYPE_ALL]);
        $token = $user->createToken('Kalender-Feed', ['calendar:feed'])->plainTextToken;

        return ['city' => $city, 'user' => $user, 'connection' => $connection, 'token' => $token];
    }

    /**
     * Legt einen nicht wiederkehrenden Gottesdienst in der angegebenen Stadt an.
     */
    private function createSingleService(City $city, string $title, string $localStart = '2026-06-07 10:00:00'): Service
    {
        $start = CarbonImmutable::parse($localStart, 'Europe/Berlin')->utc();

        return Service::factory()->createOne([
            'city_id' => $city->id,
            'date' => $start,
            'end' => $start->addHour(),
            'rrule' => '',
            'title' => $title,
            'hidden' => false,
            'event_class' => 'service',
        ]);
    }

    /**
     * Liefert den Haupt-Kalendereintrag eines Gottesdienstes.
     */
    private function mainCalendarEntry(int $serviceId): ?CalendarEntry
    {
        /** @var CalendarEntry|null $entry */
        $entry = CalendarEntry::query()
            ->where('source_type', 'service')
            ->where('source_id', (string) $serviceId)
            ->where('source_key', '')
            ->first();

        return $entry;
    }

    /**
     * Liest den ICS-Export des Benutzers für seine Gemeinde.
     */
    private function icsExportContent(User $user, string $token, City $city): string
    {
        $cityId = $city->getKey();
        self::assertIsInt($cityId);
        $response = $this->get(route('ical.export', [
            'user' => $user->getKey(),
            'token' => $token,
            'key' => 'allServices',
            'cities' => (string) $cityId,
        ]));
        $response->assertOk();
        $content = $response->getContent();
        self::assertIsString($content);

        return $content;
    }

    /**
     * Liest die serialisierten CalDAV-Objekte des Benutzers für seine Verbindung.
     *
     * @return list<string>
     */
    private function caldavExportContents(User $user, CalendarConnection $connection): array
    {
        $contents = [];
        $objects = app(CalDavObjectService::class)
            ->objectsFor($user->fresh() ?? $user, $connection->fresh() ?? $connection);
        foreach ($objects as $object) {
            $contents[] = $object->calendarData;
        }

        return $contents;
    }

    /**
     * Prüft, ob eines der Exportobjekte den gesuchten Inhalt enthält.
     *
     * @param  list<string>  $contents  Serialisierte Exportobjekte.
     */
    private function contentsContain(array $contents, string $needle): bool
    {
        foreach ($contents as $content) {
            if (str_contains($content, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Zählt die VEVENT-Blöcke über alle Exportobjekte.
     *
     * @param  list<string>  $contents  Serialisierte Exportobjekte.
     */
    private function veventCount(array $contents): int
    {
        $count = 0;
        foreach ($contents as $content) {
            $count += substr_count($content, 'BEGIN:VEVENT');
        }

        return $count;
    }
}
