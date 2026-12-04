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

        DB::connection('release_upgrade')->table('cities')->insert([
            'name' => 'Bestandsstadt',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->runMigrationProcess(['migrate', '--database=sqlite', '--force']);
        $this->assertDatabaseHas('cities', ['name' => 'Bestandsstadt'], 'release_upgrade');
        $this->assertTrue(Schema::connection('release_upgrade')->hasTable('offering_settlements'));
        $this->assertTrue(Schema::connection('release_upgrade')->hasTable('pool_user_visibility'));
        $this->assertSame(
            count(glob(database_path('migrations/*.php')) ?: []),
            DB::connection('release_upgrade')->table('migrations')->count()
        );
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
