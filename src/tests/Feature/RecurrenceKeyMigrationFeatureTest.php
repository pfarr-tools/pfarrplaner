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

use App\Calendar\Services\RecurrenceKeyBackfillService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;
use Throwable;

/**
 * Prüft die Nachfüllmigration der stabilen Serienkennung für Bestandsvorkommen.
 */
final class RecurrenceKeyMigrationFeatureTest extends TestCase
{
    private ?string $previousConnection = null;

    private string $databasePath;

    protected function setUp(): void
    {
        parent::setUp();
        $directory = storage_path('framework/testing');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        $this->databasePath = $directory.'/recurrence-key-migration-'.Str::uuid().'.sqlite';
        touch($this->databasePath);
        $sqlite = config('database.connections.sqlite');
        self::assertIsArray($sqlite);
        config(['database.connections.recurrence_migration' => array_merge(
            $sqlite,
            ['database' => $this->databasePath],
        )]);
        DB::purge('recurrence_migration');
        $this->previousConnection = DB::getDefaultConnection();
        DB::setDefaultConnection('recurrence_migration');
    }

    protected function tearDown(): void
    {
        if ($this->previousConnection !== null) {
            DB::setDefaultConnection($this->previousConnection);
        }
        DB::purge('recurrence_migration');
        if (is_file($this->databasePath)) {
            File::delete($this->databasePath);
        }
        parent::tearDown();
    }

    /**
     * Prüft Backfill, ID-Erhalt, Unique-Schutz und Rollback der Migration.
     */
    public function test_migration_backfills_existing_occurrences_and_rolls_back_cleanly(): void
    {
        $this->createBaseSchema(false);
        $now = '2026-06-01 12:00:00';
        $seriesId = DB::table('services')->insertGetId([
            'date' => '2026-06-07 08:00:00',
            'end' => '2026-06-07 09:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
            'is_allday' => false,
            'exclude_school_holidays' => false,
            'exclude_public_holidays' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('service_recurrence_exceptions')->insert([
            [
                'service_id' => $seriesId,
                'original_starts_at' => '2026-06-14 08:00:00',
                'original_ends_at' => '2026-06-14 09:00:00',
                'kind' => 'move',
                'starts_at' => '2026-06-15 13:00:00',
                'ends_at' => '2026-06-15 14:00:00',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
        $additionId = DB::table('service_recurrence_exceptions')->insertGetId([
            'service_id' => $seriesId,
            'original_starts_at' => '2026-06-20 10:00:00',
            'original_ends_at' => '2026-06-20 11:00:00',
            'kind' => 'add',
            'starts_at' => '2026-06-20 10:00:00',
            'ends_at' => '2026-06-20 11:00:00',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $singleId = DB::table('services')->insertGetId([
            'date' => '2026-06-07 08:00:00',
            'end' => '2026-06-07 09:00:00',
            'rrule' => '',
            'is_allday' => false,
            'exclude_school_holidays' => false,
            'exclude_public_holidays' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $insert = static function (int $serviceId, string $start, string $end) use ($now): int {
            return DB::table('occurences')->insertGetId([
                'service_id' => $serviceId,
                'start' => $start,
                'end' => $end,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        };
        $normalId = $insert((int) $seriesId, '2026-06-07 08:00:00', '2026-06-07 09:00:00');
        $movedId = $insert((int) $seriesId, '2026-06-15 13:00:00', '2026-06-15 14:00:00');
        $additionRowId = $insert((int) $seriesId, '2026-06-20 10:00:00', '2026-06-20 11:00:00');
        $staleId = $insert((int) $seriesId, '2026-07-04 08:00:00', '2026-07-04 09:00:00');
        $orphanId = $insert(999999, '2026-06-07 08:00:00', '2026-06-07 09:00:00');
        $singleRowId = $insert((int) $singleId, '2026-06-07 08:00:00', '2026-06-07 09:00:00');
        $originalIds = DB::table('occurences')->orderBy('id')->pluck('service_id', 'id')->all();

        $migration = $this->migration();
        $migration->up();

        self::assertTrue(Schema::hasColumn('occurences', 'recurrence_key'));
        self::assertTrue($this->hasUniqueIndex('occurences', ['service_id', 'recurrence_key']));
        self::assertSame('20260607T100000', DB::table('occurences')->where('id', $normalId)->value('recurrence_key'));
        self::assertSame('20260614T100000', DB::table('occurences')->where('id', $movedId)->value('recurrence_key'));
        self::assertSame('add-'.$additionId, DB::table('occurences')->where('id', $additionRowId)->value('recurrence_key'));
        self::assertSame('legacy-'.$staleId, DB::table('occurences')->where('id', $staleId)->value('recurrence_key'));
        self::assertSame('legacy-'.$orphanId, DB::table('occurences')->where('id', $orphanId)->value('recurrence_key'));
        self::assertSame('20260607T100000', DB::table('occurences')->where('id', $singleRowId)->value('recurrence_key'));
        self::assertSame($originalIds, DB::table('occurences')->orderBy('id')->pluck('service_id', 'id')->all());
        self::assertSame(0, DB::table('occurences')->whereNull('recurrence_key')->count());

        $duplicateBlocked = false;
        try {
            DB::table('occurences')->insert([
                'service_id' => $seriesId,
                'recurrence_key' => '20260607T100000',
                'start' => '2026-06-07 08:00:00',
                'end' => '2026-06-07 09:00:00',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (Throwable) {
            $duplicateBlocked = true;
        }
        self::assertTrue($duplicateBlocked, 'Der Unique-Index muss doppelte Altkennungen verhindern.');

        $migration->down();
        self::assertFalse(Schema::hasColumn('occurences', 'recurrence_key'));
        self::assertSame($originalIds, DB::table('occurences')->orderBy('id')->pluck('service_id', 'id')->all());

        $migration->up();
        self::assertTrue(Schema::hasColumn('occurences', 'recurrence_key'));
        self::assertTrue($this->hasUniqueIndex('occurences', ['service_id', 'recurrence_key']));
        self::assertSame('20260607T100000', DB::table('occurences')->where('id', $normalId)->value('recurrence_key'));
        self::assertSame('20260614T100000', DB::table('occurences')->where('id', $movedId)->value('recurrence_key'));
        self::assertSame('add-'.$additionId, DB::table('occurences')->where('id', $additionRowId)->value('recurrence_key'));
        self::assertSame($originalIds, DB::table('occurences')->orderBy('id')->pluck('service_id', 'id')->all());
    }

    /**
     * Prüft vorhandene Kennungen, Duplikatkonflikte und wiederholte Backfill-Läufe.
     */
    public function test_backfill_preserves_existing_keys_and_resolves_duplicates(): void
    {
        $this->createBaseSchema(true);
        $now = '2026-06-01 12:00:00';
        $seriesId = DB::table('services')->insertGetId([
            'date' => '2026-06-07 08:00:00',
            'end' => '2026-06-07 09:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
            'is_allday' => false,
            'exclude_school_holidays' => false,
            'exclude_public_holidays' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $insert = static function (int $serviceId, string $start, string $end, ?string $key) use ($now): int {
            return DB::table('occurences')->insertGetId([
                'service_id' => $serviceId,
                'recurrence_key' => $key,
                'start' => $start,
                'end' => $end,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        };
        $keepId = $insert((int) $seriesId, '2026-06-07 08:00:00', '2026-06-07 09:00:00', '20260607T100000');
        $duplicateKeyId = $insert((int) $seriesId, '2026-06-07 08:00:00', '2026-06-07 09:00:00', '20260607T100000');
        $computedId = $insert((int) $seriesId, '2026-06-14 08:00:00', '2026-06-14 09:00:00', null);
        $duplicateIntervalId = $insert((int) $seriesId, '2026-06-14 08:00:00', '2026-06-14 09:00:00', null);
        $legacyId = $insert((int) $seriesId, '2026-06-21 08:00:00', '2026-06-21 09:00:00', 'legacy-custom');
        $orphanId = $insert(999999, '2026-06-07 08:00:00', '2026-06-07 09:00:00', null);

        $service = app(RecurrenceKeyBackfillService::class);
        $updated = $service->backfill();

        self::assertSame(4, $updated);
        self::assertSame('20260607T100000', DB::table('occurences')->where('id', $keepId)->value('recurrence_key'));
        self::assertSame('legacy-'.$duplicateKeyId, DB::table('occurences')->where('id', $duplicateKeyId)->value('recurrence_key'));
        self::assertSame('20260614T100000', DB::table('occurences')->where('id', $computedId)->value('recurrence_key'));
        self::assertSame('legacy-'.$duplicateIntervalId, DB::table('occurences')->where('id', $duplicateIntervalId)->value('recurrence_key'));
        self::assertSame('legacy-custom', DB::table('occurences')->where('id', $legacyId)->value('recurrence_key'));
        self::assertSame('legacy-'.$orphanId, DB::table('occurences')->where('id', $orphanId)->value('recurrence_key'));

        Schema::table('occurences', function (Blueprint $table): void {
            $table->unique(['service_id', 'recurrence_key'], 'occurences_service_recurrence_unique');
        });
        self::assertSame(0, $service->backfill());
        $keysBefore = DB::table('occurences')->orderBy('id')->pluck('recurrence_key', 'id')->all();
        self::assertSame(0, $service->backfill());
        self::assertSame($keysBefore, DB::table('occurences')->orderBy('id')->pluck('recurrence_key', 'id')->all());
    }

    /**
     * Legt das minimale Alt-Schema für Migrationstests an.
     */
    private function createBaseSchema(bool $withRecurrenceKey): void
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
        Schema::create('occurences', function (Blueprint $table) use ($withRecurrenceKey): void {
            $table->id();
            $table->unsignedBigInteger('service_id');
            if ($withRecurrenceKey) {
                $table->string('recurrence_key', 64)->nullable();
            }
            $table->dateTime('start');
            $table->dateTime('end');
            $table->timestamps();
        });
    }

    /**
     * Lädt die zu prüfende Migrationsklasse.
     */
    private function migration(): \AddRecurrenceKeyToOccurencesTable
    {
        require_once database_path('migrations/2027_01_01_000000_add_recurrence_key_to_occurences_table.php');

        return new \AddRecurrenceKeyToOccurencesTable;
    }

    /**
     * Prüft das Vorhandensein eines Unique-Index mit exakter Spaltenfolge.
     *
     * @param  list<string>  $columns  Erwartete Spalten.
     */
    private function hasUniqueIndex(string $table, array $columns): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['unique'] ?? false) === true && ($index['columns'] ?? []) === $columns) {
                return true;
            }
        }

        return false;
    }
}
