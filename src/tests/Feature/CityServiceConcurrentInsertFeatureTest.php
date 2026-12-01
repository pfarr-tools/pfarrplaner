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

use App\Models\Places\City;
use App\Models\Service;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\CreatesApplication;

/** Prove MariaDB prevents duplicate city-service links under concurrent writes. */
final class CityServiceConcurrentInsertFeatureTest extends BaseTestCase
{
    use CreatesApplication;

    /** Ensure test setup cannot migrate a development or production database. */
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

    /** Two independent MariaDB connections racing to insert a pair leave one row. */
    public function test_concurrent_city_service_inserts_are_serialized_by_unique_constraint(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Der Nebenläufigkeitstest benötigt die isolierte MariaDB-Testumgebung.');
        }

        $this->assertSame('pfarrplaner_mariadb_test', DB::connection()->getDatabaseName());
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => RoleSeeder::class]);
        $service = Service::factory()->create();
        $city = City::factory()->create();
        $directory = sys_get_temp_dir().'/pfarrplaner-city-service-race-'.bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($directory, 0700));

        /** @var list<Process> $workers Independent PHP processes with their own MariaDB connections. */
        $workers = [];
        $startPath = $directory.'/start';

        try {
            foreach ([0, 1] as $workerIndex) {
                $worker = new Process([
                    PHP_BINARY,
                    base_path('tests/Fixtures/ConcurrentCityServiceInsert.php'),
                    (string) $city->id,
                    (string) $service->id,
                    $directory.'/ready-'.$workerIndex,
                    $startPath,
                ], base_path());
                $worker->setTimeout(30);
                $worker->start();
                $workers[] = $worker;
            }

            $readyPaths = [$directory.'/ready-0', $directory.'/ready-1'];
            $deadline = microtime(true) + 15;
            while (count(array_filter($readyPaths, 'is_file')) !== count($readyPaths)
                && microtime(true) < $deadline) {
                foreach ($workers as $worker) {
                    if (! $worker->isRunning()) {
                        $this->fail('Ein Race-Testprozess endete vor der Startbarriere: '.$worker->getErrorOutput());
                    }
                }
                usleep(10_000);
            }

            $this->assertCount(count($readyPaths), array_filter($readyPaths, 'is_file'), 'Beide Prozesse müssen die Startbarriere erreichen.');
            $this->assertNotFalse(touch($startPath));

            $exitCodes = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $exitCodes[] = $worker->getExitCode();
            }
            sort($exitCodes);

            $this->assertSame([0, 10], $exitCodes, implode("\n", array_map(
                static fn (Process $worker): string => $worker->getOutput().$worker->getErrorOutput(),
                $workers,
            )));
            $this->assertSame(1, DB::table('city_service')
                ->where('city_id', $city->id)
                ->where('service_id', $service->id)
                ->count());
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
    }
}
