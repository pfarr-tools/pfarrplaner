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

        $this->assertTrue($this->hasUniqueIndex('release_upgrade', 'city_user', ['city_id', 'user_id']));
        $this->assertTrue($this->hasUniqueIndex('release_upgrade', 'user_home', ['user_id', 'city_id']));
        $this->assertTrue($this->hasUniqueIndex('release_upgrade', 'user_scopes', ['user_id', 'city_id']));

        $this->assertSame('service', $release->table('attachments')->where('id', $attachmentId)->value('attachable_type'));
        $this->assertSame('service', $release->table('attachments')->where('id', $legacyAttachmentId)->value('attachable_type'));
        $this->assertSame('Bestandsanhang', $release->table('attachments')->where('id', $attachmentId)->value('title'));
        $this->assertSame('service', $release->table('comments')->where('id', $commentId)->value('commentable_type'));
        $this->assertSame('Bestandskommentar', $release->table('comments')->where('id', $commentId)->value('body'));
        $this->assertSame('service', $release->table('attachment_upload_sessions')->where('id', $sessionId)->value('attachable_type'));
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
