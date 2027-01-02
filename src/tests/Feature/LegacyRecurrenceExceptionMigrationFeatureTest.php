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

use App\Calendar\Services\LegacyRecurrenceExceptionBackfillService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

/**
 * Minimaler Lebenszyklus der zu prüfenden anonymen Datenmigration.
 */
interface LegacyRecurrenceMigrationLifecycle
{
    /**
     * Führt die Datenmigration aus.
     */
    public function up(): void;

    /**
     * Verweigert den automatischen Rückroll.
     */
    public function down(): void;
}

/**
 * Prüft die Rekonstruktion manueller Alt-Ausschlüsse in dauerhafte Serienabsagen.
 */
final class LegacyRecurrenceExceptionMigrationFeatureTest extends TestCase
{
    private ?string $previousConnection = null;

    private string $databasePath;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-02 12:00:00', 'Europe/Berlin'));
        Carbon::setTestNow(CarbonImmutable::parse('2027-01-02 12:00:00', 'Europe/Berlin'));
        $directory = storage_path('framework/testing');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        $this->databasePath = $directory.'/legacy-recurrence-migration-'.Str::uuid().'.sqlite';
        touch($this->databasePath);
        $sqlite = config('database.connections.sqlite');
        self::assertIsArray($sqlite);
        config(['database.connections.legacy_recurrence_migration' => array_merge(
            $sqlite,
            ['database' => $this->databasePath],
        )]);
        DB::purge('legacy_recurrence_migration');
        $this->previousConnection = DB::getDefaultConnection();
        DB::setDefaultConnection('legacy_recurrence_migration');
        $this->createBaseSchema();
    }

    protected function tearDown(): void
    {
        if ($this->previousConnection !== null) {
            DB::setDefaultConnection($this->previousConnection);
        }
        DB::purge('legacy_recurrence_migration');
        if (is_file($this->databasePath)) {
            File::delete($this->databasePath);
        }
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Prüft wiederkehrende, ganztägige, DST- und Einzeltermine samt Legacy-Kennungen.
     */
    public function test_migration_reconstructs_reconstructable_manual_cancellations(): void
    {
        $now = '2026-06-01 12:00:00';
        $weeklyId = $this->insertService([
            'date' => '2026-06-07 08:00:00',
            'end' => '2026-06-07 09:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=4',
        ], $now);
        $this->insertOccurrence($weeklyId, '2026-06-07 08:00:00', '2026-06-07 09:00:00', '20260607T100000');
        $this->insertOccurrence($weeklyId, '2026-06-14 08:00:00', '2026-06-14 09:00:00', 'legacy-14');
        $this->insertOccurrence($weeklyId, '2026-06-28 08:00:00', '2026-06-28 10:00:00', '20260628T100000');

        $dstId = $this->insertService([
            'date' => '2026-03-15 09:00:00',
            'end' => '2026-03-15 10:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=4',
        ], $now);
        $this->insertOccurrence($dstId, '2026-03-15 09:00:00', '2026-03-15 10:00:00');
        $this->insertOccurrence($dstId, '2026-03-22 09:00:00', '2026-03-22 10:00:00');
        $this->insertOccurrence($dstId, '2026-04-05 08:00:00', '2026-04-05 09:00:00');

        $allDayId = $this->insertService([
            'date' => '2026-06-06 22:00:00',
            'end' => '2026-06-07 22:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
            'is_allday' => true,
        ], $now);
        $this->insertOccurrence($allDayId, '2026-06-07 00:00:00', '2026-06-07 01:00:00', 'legacy-allday');
        $this->insertOccurrence($allDayId, '2026-06-20 22:00:00', '2026-06-21 22:00:00');

        $singleId = $this->insertService([
            'date' => '2026-06-07 09:00:00',
            'end' => '2026-06-07 10:00:00',
            'rrule' => '',
        ], $now);

        $decoupledSeriesId = $this->insertService([
            'date' => '2026-06-07 08:00:00',
            'end' => '2026-06-07 09:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=4',
        ], $now);
        $this->insertOccurrence($decoupledSeriesId, '2026-06-07 08:00:00', '2026-06-07 09:00:00');
        $this->insertOccurrence($decoupledSeriesId, '2026-06-21 08:00:00', '2026-06-21 09:00:00');
        $this->insertOccurrence($decoupledSeriesId, '2026-06-28 08:00:00', '2026-06-28 09:00:00');
        $standaloneId = $this->insertService([
            'date' => '2026-06-14 12:00:00',
            'end' => '2026-06-14 13:00:00',
            'rrule' => '',
        ], $now);
        $this->insertOccurrence($standaloneId, '2026-06-14 12:00:00', '2026-06-14 13:00:00');

        $movedKeyId = $this->insertService([
            'date' => '2026-07-05 08:00:00',
            'end' => '2026-07-05 09:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=2',
        ], $now);
        $this->insertOccurrence($movedKeyId, '2026-07-06 08:00:00', '2026-07-06 09:00:00', '20260705T100000');
        $this->insertOccurrence($movedKeyId, '2026-07-12 08:00:00', '2026-07-12 09:00:00');

        $boundedId = $this->insertService([
            'date' => '2026-08-02 08:00:00',
            'end' => '2026-08-02 09:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=4',
        ], $now);
        $this->insertOccurrence($boundedId, '2026-08-09 08:00:00', '2026-08-09 09:00:00');
        $this->insertOccurrence($boundedId, '2026-08-16 08:00:00', '2026-08-16 09:00:00');

        $occurrenceIds = DB::table('occurences')->orderBy('id')->pluck('id')->all();
        $serviceIds = DB::table('services')->orderBy('id')->pluck('id')->all();

        $migration = $this->migration();
        $migration->up();
        $migration->up();

        $this->assertCancel($weeklyId, '2026-06-21 08:00:00', '2026-06-21 09:00:00');
        self::assertSame(1, DB::table('service_recurrence_exceptions')->where('service_id', $weeklyId)->count());
        $this->assertCancel($dstId, '2026-03-29 08:00:00', '2026-03-29 09:00:00');
        self::assertSame(1, DB::table('service_recurrence_exceptions')->where('service_id', $dstId)->count());
        $this->assertCancel($allDayId, '2026-06-13 22:00:00', '2026-06-14 22:00:00');
        self::assertSame(1, DB::table('service_recurrence_exceptions')->where('service_id', $allDayId)->count());
        $this->assertCancel($singleId, '2026-06-07 09:00:00', '2026-06-07 10:00:00');
        self::assertSame(1, DB::table('service_recurrence_exceptions')->where('service_id', $singleId)->count());
        $this->assertCancel($decoupledSeriesId, '2026-06-14 08:00:00', '2026-06-14 09:00:00');
        self::assertSame(1, DB::table('service_recurrence_exceptions')->where('service_id', $decoupledSeriesId)->count());
        self::assertSame(0, DB::table('service_recurrence_exceptions')->where('service_id', $standaloneId)->count());
        self::assertSame(0, DB::table('service_recurrence_exceptions')->where('service_id', $movedKeyId)->count());
        $this->assertCancel($boundedId, '2026-08-02 08:00:00', '2026-08-02 09:00:00');
        $this->assertCancel($boundedId, '2026-08-23 08:00:00', '2026-08-23 09:00:00');
        self::assertSame(2, DB::table('service_recurrence_exceptions')->where('service_id', $boundedId)->count());
        self::assertSame($occurrenceIds, DB::table('occurences')->orderBy('id')->pluck('id')->all());
        self::assertSame($serviceIds, DB::table('services')->orderBy('id')->pluck('id')->all());
        $snapshot = $this->exceptionSnapshot();
        $summary = app(LegacyRecurrenceExceptionBackfillService::class)->backfill();
        self::assertSame(0, $summary['created']);
        self::assertSame(0, $summary['planned']);
        self::assertSame($snapshot, $this->exceptionSnapshot());
    }

    /**
     * Prüft historische Horizontgrenzen, mehrdeutige Lücken und Schutz neuer Regeln.
     */
    public function test_backfill_respects_legacy_horizon_and_skips_ambiguous_or_managed_cases(): void
    {
        $yearlyId = $this->insertService([
            'date' => '2020-06-07 08:00:00',
            'end' => '2020-06-07 09:00:00',
            'rrule' => 'FREQ=YEARLY;BYMONTH=6;BYMONTHDAY=7',
        ], '2024-05-01 12:00:00');
        foreach ([2020, 2021, 2023, 2024, 2025, 2026, 2027, 2028] as $year) {
            $this->insertOccurrence($yearlyId, sprintf('%d-06-07 08:00:00', $year), sprintf('%d-06-07 09:00:00', $year));
        }
        $ambiguousLeadingId = $this->insertService([
            'date' => '2020-06-07 08:00:00',
            'end' => '2020-06-07 09:00:00',
            'rrule' => 'FREQ=YEARLY;BYMONTH=6;BYMONTHDAY=7',
        ], '2024-05-01 12:00:00');
        $this->insertOccurrence($ambiguousLeadingId, '2027-06-07 08:00:00', '2027-06-07 09:00:00');
        $this->insertOccurrence($ambiguousLeadingId, '2028-06-07 08:00:00', '2028-06-07 09:00:00');
        $finiteBeyondRollingId = $this->insertService([
            'date' => '2026-07-07 08:00:00',
            'end' => '2026-07-07 09:00:00',
            'rrule' => 'FREQ=YEARLY;COUNT=10',
        ], '2026-06-01 12:00:00');
        foreach (range(2026, 2030) as $year) {
            $this->insertOccurrence($finiteBeyondRollingId, sprintf('%d-07-07 08:00:00', $year), sprintf('%d-07-07 09:00:00', $year));
        }
        $noRowsId = $this->insertService([
            'date' => '2026-06-07 08:00:00',
            'end' => '2026-06-07 09:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
        ], '2026-06-01 12:00:00');
        $oneRowId = $this->insertService([
            'date' => '2026-06-07 08:00:00',
            'end' => '2026-06-07 09:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
        ], '2026-06-01 12:00:00');
        $this->insertOccurrence($oneRowId, '2026-06-07 08:00:00', '2026-06-07 09:00:00');
        $holidayManagedId = $this->insertService([
            'date' => '2026-06-07 08:00:00',
            'end' => '2026-06-07 09:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
            'exclude_school_holidays' => true,
        ], '2026-06-01 12:00:00');
        $this->insertOccurrence($holidayManagedId, '2026-06-07 08:00:00', '2026-06-07 09:00:00');
        $this->insertOccurrence($holidayManagedId, '2026-06-21 08:00:00', '2026-06-21 09:00:00');
        $publicHolidayManagedId = $this->insertService([
            'date' => '2026-06-07 08:00:00',
            'end' => '2026-06-07 09:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
            'exclude_public_holidays' => true,
        ], '2026-06-01 12:00:00');
        $this->insertOccurrence($publicHolidayManagedId, '2026-06-07 08:00:00', '2026-06-07 09:00:00');
        $this->insertOccurrence($publicHolidayManagedId, '2026-06-21 08:00:00', '2026-06-21 09:00:00');
        $invalidRowsId = $this->insertService([
            'date' => '2026-06-07 08:00:00',
            'end' => '2026-06-07 09:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
        ], '2026-06-01 12:00:00');
        $this->insertOccurrence($invalidRowsId, 'kein-datum', '2026-06-07 09:00:00');
        $this->insertOccurrence($invalidRowsId, '2026-06-14 08:00:00', '2026-06-14 09:00:00');
        $trashedId = $this->insertService([
            'date' => '2026-06-07 08:00:00',
            'end' => '2026-06-07 09:00:00',
            'rrule' => '',
            'deleted_at' => '2026-06-02 12:00:00',
        ], '2026-06-01 12:00:00');

        $summary = app(LegacyRecurrenceExceptionBackfillService::class)->backfill();

        $this->assertCancel($yearlyId, '2022-06-07 08:00:00', '2022-06-07 09:00:00');
        self::assertSame(1, DB::table('service_recurrence_exceptions')->where('service_id', $yearlyId)->count());
        self::assertSame(0, DB::table('service_recurrence_exceptions')->where('service_id', $ambiguousLeadingId)->count());
        $beyondCancels = DB::table('service_recurrence_exceptions')
            ->where('service_id', $finiteBeyondRollingId)
            ->pluck('original_starts_at')
            ->all();
        self::assertSame(['2031-07-07 08:00:00'], $beyondCancels);
        self::assertSame(0, DB::table('service_recurrence_exceptions')->where('service_id', $noRowsId)->count());
        self::assertSame(0, DB::table('service_recurrence_exceptions')->where('service_id', $oneRowId)->count());
        self::assertSame(0, DB::table('service_recurrence_exceptions')->where('service_id', $holidayManagedId)->count());
        self::assertSame(0, DB::table('service_recurrence_exceptions')->where('service_id', $publicHolidayManagedId)->count());
        self::assertSame(0, DB::table('service_recurrence_exceptions')->where('service_id', $invalidRowsId)->count());
        self::assertSame(0, DB::table('service_recurrence_exceptions')->where('service_id', $trashedId)->count());
        self::assertGreaterThan(0, $summary['deferred']);
        self::assertGreaterThan(0, $summary['skipped_services']);
    }

    /**
     * Prüft Trockenlauf, Konfliktbehandlung, Kommandoausgabe und vorwärtsgerichteten Rollback.
     */
    public function test_dry_run_conflicts_command_and_forward_only_rollback(): void
    {
        $existingId = $this->insertService([
            'date' => '2026-06-07 08:00:00',
            'end' => '2026-06-07 09:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=4',
        ], '2026-06-01 12:00:00');
        $this->insertOccurrence($existingId, '2026-06-07 08:00:00', '2026-06-07 09:00:00');
        $this->insertOccurrence($existingId, '2026-06-21 08:00:00', '2026-06-21 09:00:00');
        $this->insertOccurrence($existingId, '2026-06-28 08:00:00', '2026-06-28 09:00:00');
        DB::table('service_recurrence_exceptions')->insert([
            'service_id' => $existingId,
            'original_starts_at' => '2026-06-14 08:00:00',
            'original_ends_at' => '2026-06-14 09:00:00',
            'kind' => 'move',
            'starts_at' => '2026-06-15 12:00:00',
            'ends_at' => '2026-06-15 13:00:00',
            'note' => 'Bestand',
            'created_at' => '2026-06-01 12:00:00',
            'updated_at' => '2026-06-01 12:00:00',
        ]);
        $singleId = $this->insertService([
            'date' => '2026-06-07 09:00:00',
            'end' => '2026-06-07 10:00:00',
            'rrule' => '',
        ], '2026-06-01 12:00:00');

        self::assertSame(0, Artisan::call('calendar:recurrence:backfill-legacy', ['--dry-run' => true]));
        self::assertStringContainsString('Trockenlauf', Artisan::output());
        self::assertSame(1, DB::table('service_recurrence_exceptions')->count());

        self::assertSame(0, Artisan::call('calendar:recurrence:backfill-legacy'));
        self::assertStringContainsString('Rekonstruktion', Artisan::output());
        self::assertSame(2, DB::table('service_recurrence_exceptions')->count());
        self::assertSame(1, DB::table('service_recurrence_exceptions')->where('service_id', $existingId)->count());
        self::assertDatabaseHas('service_recurrence_exceptions', [
            'service_id' => $existingId,
            'original_starts_at' => '2026-06-14 08:00:00',
            'kind' => 'move',
            'note' => 'Bestand',
        ]);
        $this->assertCancel($singleId, '2026-06-07 09:00:00', '2026-06-07 10:00:00');

        $before = $this->exceptionSnapshot();
        $migration = $this->migration();
        try {
            $migration->down();
            self::fail('Die Datenmigration darf keinen automatischen Rollback erlauben.');
        } catch (LogicException $exception) {
            self::assertStringContainsString('vorwärtsgerichtet', $exception->getMessage());
        }
        self::assertSame($before, $this->exceptionSnapshot());
    }

    /**
     * Liefert einen vergleichbaren Schnappschuss aller Serienausnahmen.
     *
     * @return list<array<string, mixed>>
     */
    private function exceptionSnapshot(): array
    {
        $rows = [];
        foreach (DB::table('service_recurrence_exceptions')->orderBy('id')->get() as $row) {
            if (! is_object($row)) {
                continue;
            }
            $rows[] = [
                'id' => $row->id ?? null,
                'service_id' => $row->service_id ?? null,
                'original_starts_at' => $row->original_starts_at ?? null,
                'original_ends_at' => $row->original_ends_at ?? null,
                'kind' => $row->kind ?? null,
                'starts_at' => $row->starts_at ?? null,
                'ends_at' => $row->ends_at ?? null,
                'overrides' => $row->overrides ?? null,
                'note' => $row->note ?? null,
                'created_at' => $row->created_at ?? null,
                'updated_at' => $row->updated_at ?? null,
            ];
        }

        return $rows;
    }

    /**
     * Legt eine Absage mit fester Rekonstruktionsnotiz nach und prüft sie.
     */
    private function assertCancel(int $serviceId, string $start, string $end): void
    {
        self::assertDatabaseHas('service_recurrence_exceptions', [
            'service_id' => $serviceId,
            'original_starts_at' => $start,
            'original_ends_at' => $end,
            'kind' => 'cancel',
            'note' => LegacyRecurrenceExceptionBackfillService::NOTE,
        ]);
    }

    /**
     * Fügt einen Gottesdienst in das minimale Alt-Schema ein.
     *
     * @param  array<string, mixed>  $attributes  Spaltenwerte.
     */
    private function insertService(array $attributes, string $updatedAt): int
    {
        $now = $updatedAt;
        $id = DB::table('services')->insertGetId(array_merge([
            'rrule' => '',
            'is_allday' => false,
            'exclude_school_holidays' => false,
            'exclude_public_holidays' => false,
            'event_class' => 'service',
            'created_at' => $now,
            'updated_at' => $now,
        ], $attributes));

        return (int) $id;
    }

    /**
     * Fügt ein materialisiertes Alt-Vorkommen ein.
     */
    private function insertOccurrence(
        int $serviceId,
        string $start,
        string $end,
        ?string $recurrenceKey = null,
    ): int {
        $id = DB::table('occurences')->insertGetId([
            'service_id' => $serviceId,
            'recurrence_key' => $recurrenceKey,
            'start' => $start,
            'end' => $end,
            'created_at' => '2026-06-01 12:00:00',
            'updated_at' => '2026-06-01 12:00:00',
        ]);

        return (int) $id;
    }

    /**
     * Legt das minimale Alt-Schema für Migrationstests an.
     */
    private function createBaseSchema(): void
    {
        Schema::create('services', function (Blueprint $table): void {
            $table->id();
            $table->dateTime('date')->nullable();
            $table->dateTime('end')->nullable();
            $table->string('rrule')->nullable()->default('');
            $table->boolean('is_allday')->default(false);
            $table->boolean('exclude_school_holidays')->default(false);
            $table->string('school_holiday_state', 8)->nullable();
            $table->boolean('exclude_public_holidays')->default(false);
            $table->string('event_class')->nullable()->default('service');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('service_recurrence_exceptions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('service_id');
            $table->dateTime('original_starts_at');
            $table->dateTime('original_ends_at')->nullable();
            $table->string('kind', 16);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->json('overrides')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });
        Schema::create('occurences', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('service_id');
            $table->string('recurrence_key', 64)->nullable();
            $table->dateTime('start');
            $table->dateTime('end');
            $table->timestamps();
        });
    }

    /**
     * Lädt die zu prüfende Datenmigration.
     *
     * @return LegacyRecurrenceMigrationLifecycle Geladene anonyme Migration mit up/down.
     */
    private function migration()
    {
        $migration = require database_path('migrations/2027_01_02_000000_backfill_legacy_recurrence_exceptions.php');
        if (! is_object($migration)
            || ! $migration instanceof Migration
            || ! method_exists($migration, 'up')
            || ! method_exists($migration, 'down')) {
            throw new \RuntimeException('Migrationsdatei lieferte keine gültige Migration.');
        }

        /** @var Migration&LegacyRecurrenceMigrationLifecycle $migration */
        return $migration;
    }
}
