<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace Tests\Feature;

use App\Services\LegacyPivotConstraintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Verify the current migration chain upgrades the archived previous release. */
final class MigrationUpgradeFeatureTest extends TestCase
{
    use RefreshDatabase;

    private const RELEASE_LAST_MIGRATION = '2026_11_22_000001_hash_legacy_user_api_tokens.php';

    private const RELEASE_MIGRATION_COUNT = 208;

    private ?string $baselineDirectory = null;

    private ?string $upgradeDatabase = null;

    /** The release baseline upgrades to the current schema without losing stored city data. */
    public function test_latest_release_database_upgrades_to_current_schema(): void
    {
        $this->baselineDirectory = storage_path('framework/testing/migration-upgrade-'.Str::uuid());
        File::makeDirectory($this->baselineDirectory, 0755, true);
        $this->upgradeDatabase = $this->baselineDirectory.'.sqlite';

        $extractor = new Process([
            'tar',
            '-xzf',
            base_path('tests/Fixtures/Migrations/v2026.22.4.tar.gz'),
            '-C',
            $this->baselineDirectory,
        ]);
        $extractor->run();
        $this->assertSame(0, $extractor->getExitCode(), $extractor->getOutput().$extractor->getErrorOutput());

        $releaseMigrationDirectory = $this->baselineDirectory.'/src/database/migrations';
        $baselineFiles = array_values(array_filter(
            glob($releaseMigrationDirectory.'/*.php') ?: [],
            static fn (string $file): bool => basename($file) <= self::RELEASE_LAST_MIGRATION
        ));
        sort($baselineFiles);
        $this->assertCount(self::RELEASE_MIGRATION_COUNT, $baselineFiles);

        $baselineHashes = [];
        $hashLines = file(
            base_path('tests/Fixtures/Migrations/v2026.22.4.sha256'),
            FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES
        ) ?: [];
        foreach ($hashLines as $hashLine) {
            $parts = explode('  ', $hashLine, 2);
            $path = $parts[1] ?? '';
            $hash = $parts[0] ?? '';
            $this->assertNotSame('', $path, 'Ungültiger Eintrag im Release-Migrationsmanifest.');
            $baselineHashes[$path] = $hash;
        }
        $this->assertCount(self::RELEASE_MIGRATION_COUNT, $baselineHashes);

        foreach ($baselineFiles as $file) {
            $relativePath = 'src/database/migrations/'.basename($file);
            $this->assertArrayHasKey($relativePath, $baselineHashes);
            $this->assertSame(
                $baselineHashes[$relativePath],
                hash_file('sha256', $file),
                'Historische Release-Migration wurde verändert: '.$relativePath
            );
        }

        $sqliteConnection = config('database.connections.sqlite');
        $this->assertIsArray($sqliteConnection);
        config(['database.connections.release_upgrade' => array_merge(
            $sqliteConnection,
            ['database' => $this->upgradeDatabase]
        )]);
        DB::purge('release_upgrade');

        $this->runMigrationProcess([
            'migrate:fresh',
            '--database=sqlite',
            '--path='.$releaseMigrationDirectory,
            '--realpath',
            '--force',
        ]);

        $release = DB::connection('release_upgrade');
        $now = now();
        $cityId = $release->table('cities')->insertGetId([
            'name' => 'Bestandsstadt',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $userId = $release->table('users')->insertGetId([
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $parishId = $release->table('parishes')->insertGetId([
            'name' => 'Altgemeinde',
            'code' => 'ALT',
            'city_id' => $cityId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $poolId = $release->table('pools')->insertGetId([
            'name' => 'Altpool',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $cityUserId = $release->table('city_user')->insertGetId([
            'city_id' => $cityId,
            'user_id' => $userId,
            'permission' => 'r',
            'sorting' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $release->table('city_user')->insert([
            'city_id' => $cityId,
            'user_id' => $userId,
            'permission' => 'w',
            'sorting' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $parishUserId = $release->table('parish_user')->insertGetId([
            'parish_id' => $parishId,
            'user_id' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $release->table('parish_user')->insert([
            'parish_id' => $parishId,
            'user_id' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $poolUserId = $release->table('pool_user')->insertGetId([
            'pool_id' => $poolId,
            'user_id' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $release->table('pool_user')->insert([
            'pool_id' => $poolId,
            'user_id' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $cityPoolId = $release->table('city_pool')->insertGetId([
            'city_id' => $cityId,
            'pool_id' => $poolId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $release->table('city_pool')->insert([
            'city_id' => $cityId,
            'pool_id' => $poolId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $userHomeId = $release->table('user_home')->insertGetId([
            'user_id' => $userId,
            'city_id' => $cityId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $release->table('user_home')->insert([
            'user_id' => $userId,
            'city_id' => $cityId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $release->table('user_scopes')->insert([
            'user_id' => $userId,
            'city_id' => $cityId,
        ]);
        $release->table('user_scopes')->insert([
            'user_id' => $userId,
            'city_id' => $cityId,
        ]);

        $attachmentId = $release->table('attachments')->insertGetId([
            'title' => 'Bestandsanhang',
            'file' => 'attachments/bestand.pdf',
            'attachable_id' => 123,
            'attachable_type' => 'App\\Models\\Service',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $legacyAttachmentId = $release->table('attachments')->insertGetId([
            'title' => 'Altklassenanhang',
            'file' => 'attachments/alt.pdf',
            'attachable_id' => 124,
            'attachable_type' => 'App\\Service',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $commentId = $release->table('comments')->insertGetId([
            'user_id' => $userId,
            'body' => 'Bestandskommentar',
            'private' => 0,
            'commentable_id' => 123,
            'commentable_type' => 'App\\Models\\Service',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $sessionId = $release->table('attachment_upload_sessions')->insertGetId([
            'user_id' => $userId,
            'attachable_type' => 'App\\Models\\Service',
            'attachable_id' => 123,
            'filename' => 'bestand.pdf',
            'size' => 10,
            'chunk_size' => 10,
            'total_chunks' => 1,
            'received_chunks' => '[]',
            'title' => 'Bestandssitzung',
            'expires_at' => $now->copy()->addHour(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $release->table('absence_user')->insert([
            'absence_id' => 999999,
            'user_id' => 999999,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $release->table('approvals')->insert([
            'absence_id' => 999999,
            'user_id' => 999999,
            'status' => 'alt',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $orphanCommentId = $release->table('comments')->insertGetId([
            'user_id' => 999999,
            'body' => 'Verwaister Bestandskommentar',
            'private' => 0,
            'commentable_id' => 123,
            'commentable_type' => 'App\\Models\\Service',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $release->table('song_songbook')->insert([
            'song_id' => 999999,
            'songbook_id' => 999999,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $release->table('user_user')->insert([
            'user_id' => $userId,
            'related_user_id' => 999999,
            'relation' => 'vacation_admin',
        ]);
        $connectionId = $release->table('calendar_connections')->insertGetId([
            'user_id' => $userId,
            'title' => 'Altverbindung',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $release->table('calendar_connection_entries')->insert([
            'calendar_connection_id' => $connectionId,
            'service_id' => 999999,
            'foreign_id' => 'verwaist',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $release->table('ad_channels')->insert([
            'name' => 'Altkanal',
            'slug' => 'altkanal',
            'city_id' => 999999,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $release->table('liturgy_blocks')->insert([
            'service_id' => 999999,
            'title' => 'Altblock',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $release->table('liturgy_items')->insert([
            'liturgy_block_id' => 999999,
            'title' => 'Altelement',
            'data_type' => 'freetext',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $releaseLocationId = $release->table('locations')->insertGetId([
            'city_id' => $cityId,
            'name' => 'Altkirche',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $serviceData = [
            'city_id' => $cityId,
            'location_id' => $releaseLocationId,
            'date' => '2026-06-07 08:00:00',
            'end' => '2026-06-07 09:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=2',
            'is_allday' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        /** @var array<int, mixed> $serviceColumns */
        $serviceColumns = $release->select('PRAGMA table_info(services)');
        foreach ($serviceColumns as $column) {
            if (! is_object($column)) {
                continue;
            }
            $columnData = get_object_vars($column);
            $rawName = $columnData['name'] ?? null;
            $columnName = is_scalar($rawName) ? (string) $rawName : '';
            if ($columnName === '' || $columnName === 'id' || array_key_exists($columnName, $serviceData)) {
                continue;
            }
            $rawNotNull = $columnData['notnull'] ?? 0;
            $notNull = is_numeric($rawNotNull) ? (int) $rawNotNull : 0;
            $default = $columnData['dflt_value'] ?? null;
            if ($notNull === 1 && $default === null) {
                $rawType = $columnData['type'] ?? '';
                $type = is_string($rawType) ? strtolower($rawType) : '';
                $serviceData[$columnName] = str_contains($type, 'int')
                    || str_contains($type, 'decimal')
                    || str_contains($type, 'real')
                    || str_contains($type, 'bool')
                    ? 0
                    : '';
            }
        }
        $releaseServiceId = $release->table('services')->insertGetId($serviceData);
        $releaseOccurrenceOneId = $release->table('occurences')->insertGetId([
            'service_id' => $releaseServiceId,
            'start' => '2026-06-07 08:00:00',
            'end' => '2026-06-07 09:00:00',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $releaseOccurrenceTwoId = $release->table('occurences')->insertGetId([
            'service_id' => $releaseServiceId,
            'start' => '2026-06-14 08:00:00',
            'end' => '2026-06-14 09:00:00',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $releaseManualCancelServiceId = $release->table('services')->insertGetId(array_merge($serviceData, [
            'rrule' => 'FREQ=WEEKLY;COUNT=4',
        ]));
        $releaseManualCancelRows = [
            ['2026-06-07 08:00:00', '2026-06-07 09:00:00'],
            ['2026-06-14 08:00:00', '2026-06-14 09:00:00'],
            ['2026-06-28 08:00:00', '2026-06-28 09:00:00'],
        ];
        foreach ($releaseManualCancelRows as $range) {
            $release->table('occurences')->insertGetId([
                'service_id' => $releaseManualCancelServiceId,
                'start' => $range[0],
                'end' => $range[1],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $this->runMigrationProcess(['migrate', '--database=sqlite', '--force']);
        $this->assertDatabaseHas('cities', ['name' => 'Bestandsstadt'], 'release_upgrade');
        $this->assertTrue(Schema::connection('release_upgrade')->hasTable('offering_settlements'));
        $this->assertTrue(Schema::connection('release_upgrade')->hasTable('pool_user_visibility'));
        $this->assertSame(
            count(glob(database_path('migrations/*.php')) ?: []),
            $release->table('migrations')->count()
        );

        $this->assertSame(1, $release->table('city_user')->where('city_id', $cityId)->where('user_id', $userId)->count());
        $this->assertSame($cityUserId, $release->table('city_user')->where('city_id', $cityId)->where('user_id', $userId)->value('id'));
        $this->assertSame(1, $release->table('parish_user')->where('parish_id', $parishId)->where('user_id', $userId)->count());
        $this->assertSame($parishUserId, $release->table('parish_user')->where('parish_id', $parishId)->where('user_id', $userId)->value('id'));
        $this->assertSame(1, $release->table('pool_user')->where('pool_id', $poolId)->where('user_id', $userId)->count());
        $this->assertSame($poolUserId, $release->table('pool_user')->where('pool_id', $poolId)->where('user_id', $userId)->value('id'));
        $this->assertSame(1, $release->table('city_pool')->where('city_id', $cityId)->where('pool_id', $poolId)->count());
        $this->assertSame($cityPoolId, $release->table('city_pool')->where('city_id', $cityId)->where('pool_id', $poolId)->value('id'));
        $this->assertSame(1, $release->table('user_home')->where('user_id', $userId)->where('city_id', $cityId)->count());
        $this->assertSame($userHomeId, $release->table('user_home')->where('user_id', $userId)->where('city_id', $cityId)->value('id'));
        $this->assertSame(1, $release->table('user_scopes')->where('user_id', $userId)->where('city_id', $cityId)->count());

        $expectedUniqueConstraints = array_merge([
            'city_service' => ['city_id', 'service_id'],
            'team_user' => ['team_id', 'user_id'],
            'pool_user_visibility' => ['user_id', 'pool_id'],
            'city_user' => ['city_id', 'user_id'],
            'parish_user' => ['parish_id', 'user_id'],
            'pool_user' => ['pool_id', 'user_id'],
            'city_pool' => ['city_id', 'pool_id'],
            'calendar_connection_city' => ['calendar_connection_id', 'city_id'],
        ], LegacyPivotConstraintService::UNIQUE_CONSTRAINTS);
        foreach ($expectedUniqueConstraints as $table => $columns) {
            $this->assertTrue(
                $this->hasUniqueIndex('release_upgrade', $table, $columns),
                'Fehlender Unique-Index nach Upgrade: '.$table.' ('.implode(', ', $columns).')'
            );
        }

        foreach (LegacyPivotConstraintService::FOREIGN_KEYS as $table => $definitions) {
            foreach ($definitions as $column => $foreignTable) {
                $this->assertTrue(
                    $this->hasCascadeForeignKey('release_upgrade', $table, $column, $foreignTable),
                    'Fehlender kaskadierender Fremdschlüssel nach Upgrade: '.$table.'.'.$column
                );
            }
        }

        $this->assertSame(0, $release->table('absence_user')->where('absence_id', 999999)->count());
        $this->assertSame(0, $release->table('approvals')->where('absence_id', 999999)->count());
        $this->assertSame(0, $release->table('comments')->where('id', $orphanCommentId)->count());
        $this->assertSame(0, $release->table('song_songbook')->where('song_id', 999999)->count());
        $this->assertSame(0, $release->table('user_user')->where('related_user_id', 999999)->count());
        $this->assertSame(0, $release->table('calendar_connection_entries')->where('service_id', 999999)->count());
        $this->assertSame(0, $release->table('ad_channels')->where('city_id', 999999)->count());
        $this->assertSame(0, $release->table('liturgy_blocks')->where('service_id', 999999)->count());
        $this->assertSame(0, $release->table('liturgy_items')->where('liturgy_block_id', 999999)->count());

        $this->assertSame('service', $release->table('attachments')->where('id', $attachmentId)->value('attachable_type'));
        $this->assertSame('service', $release->table('attachments')->where('id', $legacyAttachmentId)->value('attachable_type'));
        $this->assertSame('Bestandsanhang', $release->table('attachments')->where('id', $attachmentId)->value('title'));
        $this->assertSame('service', $release->table('comments')->where('id', $commentId)->value('commentable_type'));
        $this->assertSame('Bestandskommentar', $release->table('comments')->where('id', $commentId)->value('body'));
        $this->assertSame('service', $release->table('attachment_upload_sessions')->where('id', $sessionId)->value('attachable_type'));
        $this->assertTrue($this->hasUniqueIndex('release_upgrade', 'occurences', ['service_id', 'recurrence_key']));
        $this->assertSame('20260607T100000', $release->table('occurences')->where('id', $releaseOccurrenceOneId)->value('recurrence_key'));
        $this->assertSame('20260614T100000', $release->table('occurences')->where('id', $releaseOccurrenceTwoId)->value('recurrence_key'));
        $this->assertSame(2, $release->table('occurences')->where('service_id', $releaseServiceId)->count());
        $this->assertSame(1, $release->table('service_recurrence_exceptions')
            ->where('service_id', $releaseManualCancelServiceId)
            ->count());
        $this->assertDatabaseHas('service_recurrence_exceptions', [
            'service_id' => $releaseManualCancelServiceId,
            'original_starts_at' => '2026-06-21 08:00:00',
            'original_ends_at' => '2026-06-21 09:00:00',
            'kind' => 'cancel',
        ], 'release_upgrade');
        $this->assertSame(3, $release->table('occurences')->where('service_id', $releaseManualCancelServiceId)->count());
    }

    /** Remove the test's isolated database connection and migration snapshot. */
    protected function tearDown(): void
    {
        DB::purge('release_upgrade');
        if ($this->baselineDirectory !== null) {
            File::deleteDirectory($this->baselineDirectory);
        }
        if ($this->upgradeDatabase !== null) {
            File::delete($this->upgradeDatabase);
        }

        parent::tearDown();
    }

    /**
     * Prüft einen kaskadierenden Fremdschlüssel auf einer Upgrade-Verbindung.
     *
     * @param  string  $connection  Verbindungsname.
     * @param  string  $table  Tabellenname.
     * @param  string  $column  Fremdschlüsselspalte.
     * @param  string  $foreignTable  Referenzierte Tabelle.
     */
    private function hasCascadeForeignKey(string $connection, string $table, string $column, string $foreignTable): bool
    {
        foreach (Schema::connection($connection)->getForeignKeys($table) as $foreignKey) {
            $onDelete = $foreignKey['on_delete'] ?? null;
            if (($foreignKey['columns'] ?? []) === [$column]
                && ($foreignKey['foreign_table'] ?? null) === $foreignTable
                && is_string($onDelete)
                && strtolower($onDelete) === 'cascade') {
                return true;
            }
        }

        return false;
    }

    /**
     * Prüft das Vorhandensein eines Unique-Index auf einer Upgrade-Verbindung.
     *
     * @param  string  $connection  Verbindungsname.
     * @param  string  $table  Tabellenname.
     * @param  list<string>  $columns  Erwartete Spalten in Reihenfolge.
     */
    private function hasUniqueIndex(string $connection, string $table, array $columns): bool
    {
        foreach (Schema::connection($connection)->getIndexes($table) as $index) {
            $indexColumns = $index['columns'] ?? [];
            if (($index['unique'] ?? false) === true && is_array($indexColumns) && $indexColumns === $columns) {
                return true;
            }
        }

        return false;
    }

    /**
     * Run a Laravel migration in a child process with only the isolated SQLite database.
     *
     * @param  list<string>  $arguments  Arguments passed to `artisan`.
     */
    private function runMigrationProcess(array $arguments): void
    {
        $process = new Process(
            [PHP_BINARY, base_path('artisan'), ...$arguments],
            base_path(),
            [
                'APP_ENV' => 'testing',
                'DB_CONNECTION' => 'sqlite',
                'DB_DATABASE' => $this->upgradeDatabase ?? throw new \LogicException('Upgrade-Testdatenbank fehlt.'),
                'APP_KEY' => 'base64:MTIzNDU2Nzg5MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTI=',
                'DATABASE_KEY' => 'base64:MTIzNDU2Nzg5MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTI=',
                'APP_NAME' => 'Pfarrplaner',
                'PUSHER_APP_ID' => '1',
                'PUSHER_APP_KEY' => 'testing-key',
                'PUSHER_APP_SECRET' => 'testing-secret',
            ]
        );
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
    }
}
