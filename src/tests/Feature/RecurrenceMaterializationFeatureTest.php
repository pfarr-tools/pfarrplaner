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

use App\Calendar\Data\RecurrenceOccurrence;
use App\Calendar\Services\RecurrenceExceptionService;
use App\Calendar\Services\RecurrenceMaterializationService;
use App\Models\Calendar\CalendarHolidayCoverage;
use App\Models\Calendar\Occurence;
use App\Models\Calendar\SchoolHolidayPeriod;
use App\Models\Calendar\ServiceRecurrenceException;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Prüft die materialisierte Serienprojektion inklusive Ausnahmen und Horizont.
 */
class RecurrenceMaterializationFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        foreach (range((int) date('Y') - 2, (int) date('Y') + 3) as $year) {
            Storage::put("liturgy/{$year}.json", '{"Tage":[]}');
        }
        Storage::put('liturgy/.json', '{"Tage":[]}');
    }

    public function test_observer_materializes_series_with_holiday_exclusion_and_durable_cancel(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-01 12:00:00', 'Europe/Berlin'));
        CalendarHolidayCoverage::query()->create([
            'state' => 'BW', 'year' => 2026, 'kind' => 'school', 'source' => 'test',
        ]);
        SchoolHolidayPeriod::query()->create([
            'state' => 'BW', 'name' => 'Ferien', 'starts_on' => '2026-06-13', 'ends_on' => '2026-06-15',
            'source' => 'test',
        ]);
        $service = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-06-07 07:00:00', 'UTC'),
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
            'exclude_school_holidays' => true,
            'school_holiday_state' => 'BW',
        ]);
        CarbonImmutable::setTestNow();
        self::assertSame(2, Occurence::query()->where('service_id', $service->id)->count());

        app(RecurrenceExceptionService::class)->cancelOccurrence(
            $service,
            CarbonImmutable::parse('2026-06-21 07:00:00', 'UTC'),
        );
        $service->update(['title' => 'Geänderter Titel']);

        self::assertSame(1, Occurence::query()->where('service_id', $service->id)->count());
        self::assertDatabaseHas('occurences', [
            'service_id' => $service->id,
            'start' => '2026-06-07 07:00:00',
        ]);
    }

    public function test_refresh_command_is_idempotent_and_keeps_single_occurrences(): void
    {
        $series = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-06-07 07:00:00', 'UTC'),
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
        ]);
        $single = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2020-01-01 10:00:00', 'UTC'),
            'rrule' => '',
        ]);
        Occurence::query()->where('service_id', $series->id)->delete();

        self::assertSame(0, Artisan::call('calendar:recurrence:refresh'));
        self::assertStringContainsString('1 wiederkehrende Gottesdienste aktualisiert.', Artisan::output());

        self::assertSame(3, Occurence::query()->where('service_id', $series->id)->count());
        self::assertSame(1, Occurence::query()->where('service_id', $single->id)->count());
    }

    /**
     * Prüft, dass unveränderte Geschwistervorkommen bei Ausnahmeänderungen ihre IDs behalten.
     */
    public function test_sync_preserves_ids_of_unchanged_siblings_across_exception_changes(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-01 12:00:00', 'Europe/Berlin'));
        try {
            $service = Service::factory()->createOne([
                'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
                'rrule' => 'FREQ=WEEKLY;COUNT=4',
            ]);
            $serviceId = $service->getKey();
            self::assertIsInt($serviceId);
            $initial = $this->occurrencesByRecurrenceKey($serviceId);
            self::assertCount(4, $initial);
            $ids = [];
            foreach ($initial as $key => $row) {
                $ids[$key] = $this->occurrenceId($row);
            }
            $exceptions = app(RecurrenceExceptionService::class);
            $exceptions->cancelOccurrence(
                $service,
                CarbonImmutable::parse('2026-06-14 10:00:00', 'Europe/Berlin')->utc(),
            );
            $afterCancel = $this->occurrencesByRecurrenceKey($serviceId);
            self::assertCount(3, $afterCancel);
            self::assertArrayNotHasKey('20260614T100000', $afterCancel);
            self::assertSame($ids['20260607T100000'], $this->occurrenceId($afterCancel['20260607T100000']));
            self::assertSame($ids['20260621T100000'], $this->occurrenceId($afterCancel['20260621T100000']));
            self::assertSame($ids['20260628T100000'], $this->occurrenceId($afterCancel['20260628T100000']));

            $exceptions->moveOccurrence(
                $service,
                CarbonImmutable::parse('2026-06-21 10:00:00', 'Europe/Berlin')->utc(),
                CarbonImmutable::parse('2026-06-22 15:00:00', 'Europe/Berlin')->utc(),
                CarbonImmutable::parse('2026-06-22 16:00:00', 'Europe/Berlin')->utc(),
            );
            $afterMove = $this->occurrencesByRecurrenceKey($serviceId);
            self::assertCount(3, $afterMove);
            self::assertSame($ids['20260621T100000'], $this->occurrenceId($afterMove['20260621T100000']));
            self::assertSame('2026-06-22 13:00:00', $afterMove['20260621T100000']->start?->utc()->format('Y-m-d H:i:s'));
            self::assertSame($ids['20260607T100000'], $this->occurrenceId($afterMove['20260607T100000']));
            self::assertSame($ids['20260628T100000'], $this->occurrenceId($afterMove['20260628T100000']));

            $exceptions->moveOccurrence(
                $service,
                CarbonImmutable::parse('2026-06-21 10:00:00', 'Europe/Berlin')->utc(),
                CarbonImmutable::parse('2026-06-23 15:00:00', 'Europe/Berlin')->utc(),
                CarbonImmutable::parse('2026-06-23 16:00:00', 'Europe/Berlin')->utc(),
            );
            $afterMoveUpdate = $this->occurrencesByRecurrenceKey($serviceId);
            self::assertSame($ids['20260621T100000'], $this->occurrenceId($afterMoveUpdate['20260621T100000']));
            self::assertSame($ids['20260607T100000'], $this->occurrenceId($afterMoveUpdate['20260607T100000']));
            self::assertSame($ids['20260628T100000'], $this->occurrenceId($afterMoveUpdate['20260628T100000']));

            $addition = $exceptions->addOccurrence(
                $service,
                CarbonImmutable::parse('2026-06-30 18:00:00', 'Europe/Berlin')->utc(),
                CarbonImmutable::parse('2026-06-30 19:00:00', 'Europe/Berlin')->utc(),
            );
            $additionKey = 'add-'.$addition->id;
            $afterAdd = $this->occurrencesByRecurrenceKey($serviceId);
            self::assertArrayHasKey($additionKey, $afterAdd);
            self::assertSame($ids['20260607T100000'], $this->occurrenceId($afterAdd['20260607T100000']));
            self::assertSame($ids['20260621T100000'], $this->occurrenceId($afterAdd['20260621T100000']));
            self::assertSame($ids['20260628T100000'], $this->occurrenceId($afterAdd['20260628T100000']));
            $addition->delete();
            $afterDeleteAddition = $this->occurrencesByRecurrenceKey($serviceId);
            self::assertArrayNotHasKey($additionKey, $afterDeleteAddition);
            self::assertSame($ids['20260607T100000'], $this->occurrenceId($afterDeleteAddition['20260607T100000']));

            $move = ServiceRecurrenceException::query()
                ->where('service_id', $serviceId)
                ->where('kind', ServiceRecurrenceException::KIND_MOVE)
                ->firstOrFail();
            $move->delete();
            $afterDeleteMove = $this->occurrencesByRecurrenceKey($serviceId);
            self::assertSame($ids['20260621T100000'], $this->occurrenceId($afterDeleteMove['20260621T100000']));
            self::assertSame('2026-06-21 08:00:00', $afterDeleteMove['20260621T100000']->start?->utc()->format('Y-m-d H:i:s'));
            self::assertSame($ids['20260607T100000'], $this->occurrenceId($afterDeleteMove['20260607T100000']));
            self::assertSame($ids['20260628T100000'], $this->occurrenceId($afterDeleteMove['20260628T100000']));
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    /**
     * Lädt materialisierte Vorkommen nach ihrer stabilen Recurrence-ID.
     *
     * @return array<string, Occurence>
     */
    private function occurrencesByRecurrenceKey(int $serviceId): array
    {
        $rows = [];
        foreach (Occurence::query()->where('service_id', $serviceId)->get() as $row) {
            $key = $row->getAttribute('recurrence_key');
            self::assertIsString($key);
            $rows[$key] = $row;
        }

        return $rows;
    }

    /**
     * Liefert die ganzzahlige Kennung eines materialisierten Vorkommens.
     */
    private function occurrenceId(Occurence $occurrence): int
    {
        $id = $occurrence->getKey();
        self::assertIsInt($id);

        return $id;
    }

    /**
     * Prüft Bereinigung und ID-Erhalt außerhalb des rollierenden Materialisierungshorizonts.
     */
    public function test_exception_changes_reconcile_occurrences_outside_regular_horizon(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-01 12:00:00', 'Europe/Berlin'));
        try {
            $service = Service::factory()->createOne([
                'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
                'rrule' => 'FREQ=WEEKLY;UNTIL=20321231T225959Z',
            ]);
            $serviceId = $service->getKey();
            self::assertIsInt($serviceId);
            $originalKey = '20320104T100000';
            $originalStart = CarbonImmutable::parse('2032-01-04 09:00:00', 'UTC');
            $originalEnd = CarbonImmutable::parse('2032-01-04 10:00:00', 'UTC');
            $occurrence = new RecurrenceOccurrence(
                recurrenceId: $originalKey,
                originalStartsAt: $originalStart,
                originalEndsAt: $originalEnd,
                startsAt: $originalStart,
                endsAt: $originalEnd,
                allDay: false,
            );
            $materializer = app(RecurrenceMaterializationService::class);
            $row = $materializer->ensureOccurrence($service, $occurrence);
            $rowId = $this->occurrenceId($row);
            self::assertSame($originalKey, $row->getAttribute('recurrence_key'));

            $exceptions = app(RecurrenceExceptionService::class);
            $movedStart = CarbonImmutable::parse('2032-01-05 09:00:00', 'UTC');
            $movedEnd = CarbonImmutable::parse('2032-01-05 10:00:00', 'UTC');
            $move = $exceptions->moveOccurrence(
                $service,
                $originalStart,
                $movedStart,
                $movedEnd,
            );
            $movedRow = Occurence::query()->find($rowId);
            self::assertInstanceOf(Occurence::class, $movedRow);
            self::assertSame('2032-01-05 09:00:00', $movedRow->start?->utc()->format('Y-m-d H:i:s'));
            self::assertSame($originalKey, $movedRow->getAttribute('recurrence_key'));

            $move->delete();
            $restoredRow = Occurence::query()->find($rowId);
            self::assertInstanceOf(Occurence::class, $restoredRow);
            self::assertSame('2032-01-04 09:00:00', $restoredRow->start?->utc()->format('Y-m-d H:i:s'));

            $exceptions->cancelOccurrence($service, $originalStart);
            self::assertDatabaseMissing('occurences', ['id' => $rowId]);
            self::assertSame(0, Occurence::query()
                ->where('service_id', $serviceId)
                ->where('recurrence_key', $originalKey)
                ->count());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    /**
     * Prüft Übernahme von NULL-/Legacy-Zeilen, Duplikatbereinigung und idempotente Läufe.
     */
    public function test_sync_adopts_legacy_rows_removes_duplicates_and_keeps_ids_on_repeat(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-01 12:00:00', 'Europe/Berlin'));
        try {
            $service = Service::factory()->createOne([
                'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
                'rrule' => 'FREQ=WEEKLY;COUNT=3',
            ]);
            $serviceId = $service->getKey();
            self::assertIsInt($serviceId);
            $initial = $this->occurrencesByRecurrenceKey($serviceId);
            $june7Id = $this->occurrenceId($initial['20260607T100000']);
            $june14Id = $this->occurrenceId($initial['20260614T100000']);
            $june21Id = $this->occurrenceId($initial['20260621T100000']);

            DB::table('occurences')->where('id', $june14Id)->update(['recurrence_key' => null]);
            DB::table('occurences')->where('id', $june21Id)->update(['recurrence_key' => 'legacy-'.$june21Id]);
            $duplicateId = DB::table('occurences')->insertGetId([
                'service_id' => $serviceId,
                'recurrence_key' => null,
                'start' => '2026-06-07 08:00:00',
                'end' => '2026-06-07 09:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('occurences')->where('id', $june7Id)->update(['recurrence_key' => null]);

            $materializer = app(RecurrenceMaterializationService::class);
            self::assertSame(3, $materializer->sync($service));
            $after = $this->occurrencesByRecurrenceKey($serviceId);
            self::assertSame($june7Id, $this->occurrenceId($after['20260607T100000']));
            self::assertSame($june14Id, $this->occurrenceId($after['20260614T100000']));
            self::assertSame($june21Id, $this->occurrenceId($after['20260621T100000']));
            self::assertDatabaseMissing('occurences', ['id' => $duplicateId]);
            self::assertSame($june7Id, DB::table('occurences')
                ->where('id', $june7Id)
                ->where('recurrence_key', '20260607T100000')
                ->value('id'));
            $snapshot = Occurence::query()->where('service_id', $serviceId)->orderBy('id')
                ->get(['id', 'recurrence_key', 'start', 'end', 'updated_at'])->toArray();
            self::assertSame(3, $materializer->sync($service));
            self::assertSame($snapshot, Occurence::query()->where('service_id', $serviceId)->orderBy('id')
                ->get(['id', 'recurrence_key', 'start', 'end', 'updated_at'])->toArray());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
