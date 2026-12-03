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

use App\Models\People\User;
use App\Models\Seating\Booking;
use App\Models\Service;
use App\Services\RoleService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\CreatesApplication;

/**
 * Prüft, dass parallele Anmeldungen denselben Platz nicht doppelt vergeben.
 *
 * Der Test läuft nur in einer isolierten Datenbank. Auf MariaDB startet er zwei
 * PHP-Prozesse mit eigenen Verbindungen; auf SQLite wird er übersprungen, weil
 * dort keine echte Nebenläufigkeit zwischen Prozessen geprüft werden kann.
 */
final class BookingConcurrencyFeatureTest extends BaseTestCase
{
    use CreatesApplication;

    /** Verhindert, dass der Test eine Entwicklungs- oder Produktionsdatenbank migriert. */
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

    /** Zwei Prozesse um denselben letzten Platz ergeben genau eine Buchung. */
    public function test_concurrent_bookings_do_not_duplicate_a_seat(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Der Nebenläufigkeitstest benötigt die isolierte MariaDB-Testumgebung.');
        }

        $this->assertSame('pfarrplaner_mariadb_test', DB::connection()->getDatabaseName());
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => RoleSeeder::class]);

        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $service = Service::factory()->create(['registration_max' => 1]);
        $directory = sys_get_temp_dir().'/pfarrplaner-booking-race-'.bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($directory, 0700));

        /** @var list<Process> $workers Prozesse mit unabhängigen MariaDB-Verbindungen. */
        $workers = [];
        $startPath = $directory.'/start';

        try {
            foreach ([0, 1] as $workerIndex) {
                $worker = new Process([
                    PHP_BINARY,
                    base_path('tests/Feature/Fixtures/ConcurrentBookingCreate.php'),
                    (string) $service->id,
                    (string) $user->id,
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

            foreach ($workers as $worker) {
                $worker->wait();
            }

            $exitCodes = array_map(static fn (Process $worker): int => (int) $worker->getExitCode(), $workers);
            sort($exitCodes);
            $this->assertSame([0, 10], $exitCodes, implode("\n", array_map(
                static fn (Process $worker): string => $worker->getOutput().$worker->getErrorOutput(),
                $workers,
            )));
            $this->assertSame(1, Booking::query()->where('service_id', $service->id)->count());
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
