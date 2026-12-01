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

use App\Models\OfferingSettlement;
use App\Models\Places\City;
use App\Models\Service;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\CreatesApplication;

/** Prove concurrent finalization returns one immutable settlement in MariaDB. */
final class OfferingSettlementConcurrentFinalizationFeatureTest extends BaseTestCase
{
    use CreatesApplication;

    /** Ensure this concurrent test cannot migrate a development or production database. */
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

    /** Two PHP processes finalizing one service receive the same settlement. */
    public function test_concurrent_finalization_returns_one_settlement(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Der Nebenläufigkeitstest benötigt die isolierte MariaDB-Testumgebung.');
        }

        $this->assertSame('pfarrplaner_mariadb_test', DB::connection()->getDatabaseName());
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => RoleSeeder::class]);
        $city = City::factory()->create();
        $service = Service::factory()->create([
            'city_id' => $city->id,
            'offering_amount' => '12.50',
            'offerings_counter1' => 'Anna',
            'offerings_counter2' => 'Bernd',
        ]);
        $directory = sys_get_temp_dir().'/pfarrplaner-offering-finalization-race-'.bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($directory, 0700));

        /** @var list<Process> $workers Independent PHP processes with their own MariaDB connections. */
        $workers = [];
        $startPath = $directory.'/start';

        try {
            foreach ([0, 1] as $workerIndex) {
                $worker = new Process([
                    PHP_BINARY,
                    base_path('tests/Fixtures/ConcurrentOfferingSettlementFinalization.php'),
                    (string) $service->id,
                    $directory.'/ready-'.$workerIndex,
                    $startPath,
                    $directory.'/storage-'.$workerIndex,
                ], base_path());
                $worker->setTimeout(60);
                $worker->start();
                $workers[] = $worker;
            }

            $readyPaths = [$directory.'/ready-0', $directory.'/ready-1'];
            $deadline = microtime(true) + 30;
            while (count(array_filter($readyPaths, 'is_file')) !== count($readyPaths)
                && microtime(true) < $deadline) {
                foreach ($workers as $worker) {
                    if (! $worker->isRunning()) {
                        $this->fail('Ein Finalisierungsprozess endete vor der Startbarriere: '.$worker->getErrorOutput());
                    }
                }
                usleep(10_000);
            }

            $this->assertCount(count($readyPaths), array_filter($readyPaths, 'is_file'), 'Beide Prozesse müssen die Startbarriere erreichen.');
            $this->assertNotFalse(touch($startPath));

            foreach ($workers as $worker) {
                $worker->wait();
            }

            $this->assertSame([0, 0], array_map(
                static fn (Process $worker): int => (int) $worker->getExitCode(),
                $workers,
            ), implode("\n", array_map(
                static fn (Process $worker): string => $worker->getOutput().$worker->getErrorOutput(),
                $workers,
            )));

            $settlementIds = array_map(
                static fn (Process $worker): string => trim($worker->getOutput()),
                $workers,
            );
            $this->assertMatchesRegularExpression('/^\d+$/', $settlementIds[0]);
            $this->assertSame($settlementIds[0], $settlementIds[1]);
            $this->assertSame(1, OfferingSettlement::query()
                ->where('service_id', $service->id)
                ->where('status', 'finalized')
                ->count());
            $this->assertDatabaseHas('offering_settlements', [
                'id' => (int) $settlementIds[0],
                'service_id' => $service->id,
                'revision' => 1,
                'status' => 'finalized',
            ]);
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(1);
                }
            }
            File::deleteDirectory($directory);
        }
    }
}
