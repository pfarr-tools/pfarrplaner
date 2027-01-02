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
use App\Calendar\Services\CalendarProjectionService;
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

        app(CalendarProjectionService::class)->projectSource('service', (string) $serviceId);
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
}
