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

use App\Models\Calendar\Occurence;
use App\Models\Places\City;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\CreatesApplication;

/**
 * Prüft konkurrierende Materialisierung desselben Serienvorkommens unter MariaDB.
 */
final class OccurrenceMaterializationConcurrencyFeatureTest extends BaseTestCase
{
    use CreatesApplication;

    /** Stellt sicher, dass der Test keine Entwicklungs- oder Produktionsdatenbank migriert. */
    protected function setUp(): void
    {
        $environment = getenv('APP_ENV');
        $connection = getenv('DB_CONNECTION');
        $database = getenv('DB_DATABASE');
        $isolatedSQLite = $connection === 'sqlite'
            && ($database === ':memory:' || str_contains((string) $database, 'testing') || str_ends_with((string) $database, '.test.sqlite'));
        $isolatedMariaDB = $connection === 'mysql'
            && getenv('DB_HOST') === 'mariadb'
            && getenv('DB_PORT') === '3306'
            && $database === 'pfarrplaner_mariadb_test'
            && getenv('DB_USERNAME') === 'pfarrplaner_test';

        if ($environment !== 'testing' || ! ($isolatedSQLite || $isolatedMariaDB)) {
            throw new \RuntimeException('PHPUnit abgebrochen: Nebenläufigkeitstest benötigt eine isolierte Testdatenbank.');
        }

        parent::setUp();
    }

    /** Parallele ensure- und sync-Aufrufe erzeugen genau eine Zeile mit gemeinsamer ID. */
    public function test_concurrent_materialization_and_sync_share_one_stable_occurrence(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Der Nebenläufigkeitstest benötigt die isolierte MariaDB-Testumgebung.');
        }

        $this->assertSame('pfarrplaner_mariadb_test', DB::connection()->getDatabaseName());
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => RoleSeeder::class]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-01 12:00:00', 'Europe/Berlin'));
        try {
            $city = City::factory()->createOne();
            $service = Service::factory()->createOne([
                'city_id' => $city->id,
                'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
                'rrule' => 'FREQ=WEEKLY;UNTIL=20321231T225959Z',
            ]);
            $serviceId = $service->getKey();
            self::assertIsInt($serviceId);
            $directory = sys_get_temp_dir().'/pfarrplaner-occurrence-race-'.bin2hex(random_bytes(8));
            self::assertTrue(mkdir($directory, 0700));
            $startPath = $directory.'/start';
            /** @var list<Process> $workers */
            $workers = [];
            $modes = ['ensure', 'ensure', 'sync'];
            try {
                foreach ($modes as $index => $mode) {
                    $worker = new Process([
                        PHP_BINARY,
                        base_path('tests/Fixtures/ConcurrentOccurrenceMaterialization.php'),
                        $mode,
                        (string) $serviceId,
                        '20320104T100000',
                        '2032-01-04 09:00:00',
                        '2032-01-04 10:00:00',
                        $directory.'/ready-'.$index,
                        $startPath,
                    ], base_path());
                    $worker->setTimeout(60);
                    $worker->start();
                    $workers[] = $worker;
                }
                $readyPaths = [$directory.'/ready-0', $directory.'/ready-1', $directory.'/ready-2'];
                $deadline = microtime(true) + 45;
                while (count(array_filter($readyPaths, 'is_file')) !== count($readyPaths)
                    && microtime(true) < $deadline) {
                    foreach ($workers as $worker) {
                        if (! $worker->isRunning()) {
                            $this->fail('Ein Race-Testprozess endete vor der Startbarriere: '.$worker->getErrorOutput());
                        }
                    }
                    usleep(10_000);
                }
                self::assertCount(count($readyPaths), array_filter($readyPaths, 'is_file'));
                self::assertNotFalse(touch($startPath));
                foreach ($workers as $worker) {
                    $worker->wait();
                }
                $exitCodes = array_map(static fn (Process $worker): int => (int) $worker->getExitCode(), $workers);
                self::assertSame([0, 0, 0], $exitCodes, implode("\n", array_map(
                    static fn (Process $worker): string => $worker->getOutput().$worker->getErrorOutput(),
                    $workers,
                )));
                $ensureIds = [
                    trim($workers[0]->getOutput()),
                    trim($workers[1]->getOutput()),
                ];
                self::assertMatchesRegularExpression('/^\d+$/', $ensureIds[0]);
                self::assertSame($ensureIds[0], $ensureIds[1]);
                self::assertStringStartsWith('sync:', trim($workers[2]->getOutput()));
                $rows = Occurence::query()
                    ->where('service_id', $serviceId)
                    ->where('recurrence_key', '20320104T100000')
                    ->get();
                self::assertCount(1, $rows);
                $rowKey = $rows->firstOrFail()->getKey();
                self::assertIsInt($rowKey);
                self::assertSame((int) $ensureIds[0], $rowKey);
            } finally {
                foreach ($workers as $worker) {
                    if ($worker->isRunning()) {
                        $worker->stop(1);
                    }
                }
                foreach (glob($directory.'/*') ?: [] as $path) {
                    unlink($path);
                }
                rmdir($directory);
            }
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
