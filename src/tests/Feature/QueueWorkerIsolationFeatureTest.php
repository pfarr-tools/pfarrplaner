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

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Testjob, der genau eine Markierung in der isolierten Testdatenbank schreibt.
 *
 * Die Klasse liegt bewusst bei diesem Test, damit der Worker ohne Änderung an
 * der Anwendung gegen eine eigene Jobtabelle und Datenbank getestet werden kann.
 */
class QueueWorkerProbeJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Erzeugt einen Testjob mit einer wiedererkennbaren Markierung. */
    public function __construct(private readonly string $marker) {}

    /** Schreibt die Markierung als Beleg für die Verarbeitung in die Test-DB. */
    public function handle(): void
    {
        DB::table('queue_worker_probe')->insert([
            'marker' => $this->marker,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

/** Prüft `queue:work` gegen die isolierte SQLite-Testdatenbank. */
final class QueueWorkerIsolationFeatureTest extends TestCase
{
    /**
     * Erzeugt die Warteschlangen- und Belegtabelle vor jedem Testlauf.
     *
     * Das Schema der Jobtabelle entspricht der Laravel-Migration `create_jobs_table`:
     * `DatabaseQueue` reserviert Jobs über `reserved_at` und prüft `available_at`.
     * Andere Spaltennamen lassen den echten Worker zwar den Job einlesen, aber
     * nicht mehr reservieren oder löschen.
     */
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('queue.default', 'database');
        config()->set('queue.connections.database.table', 'jobs');

        Schema::dropIfExists('queue_worker_probe');
        Schema::dropIfExists('jobs');
        Schema::create('jobs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        Schema::create('queue_worker_probe', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('marker');
            $table->timestamps();
        });
    }

    /** Verarbeitet genau einen Job und beendet den Worker fehlerfrei. */
    public function test_queue_worker_processes_one_job_and_exits_cleanly(): void
    {
        Queue::push(new QueueWorkerProbeJob('erster-job'));

        $exitCode = Artisan::call('queue:work', [
            'connection' => 'database',
            '--queue' => 'default',
            '--once' => true,
            '--sleep' => 0,
            '--memory' => 1024,
            '--quiet' => true,
        ]);

        self::assertSame(0, $exitCode, Artisan::output());
        self::assertSame(0, DB::table('jobs')->count());
        self::assertSame(['erster-job'], DB::table('queue_worker_probe')->pluck('marker')->all());
    }

    /** Beendet einen leeren Worker ohne Verarbeitung sauber und ohne Restjobs zu verlieren. */
    public function test_queue_worker_stops_when_empty_and_keeps_pending_jobs(): void
    {
        Queue::push(new QueueWorkerProbeJob('erster-job'));
        Queue::push(new QueueWorkerProbeJob('zweiter-job'));

        $firstExitCode = Artisan::call('queue:work', [
            'connection' => 'database',
            '--queue' => 'default',
            '--once' => true,
            '--sleep' => 0,
            '--memory' => 1024,
            '--quiet' => true,
        ]);
        $remainingExitCode = Artisan::call('queue:work', [
            'connection' => 'database',
            '--queue' => 'default',
            '--stop-when-empty' => true,
            '--sleep' => 0,
            '--memory' => 1024,
            '--quiet' => true,
        ]);
        $idleExitCode = Artisan::call('queue:work', [
            'connection' => 'database',
            '--queue' => 'default',
            '--stop-when-empty' => true,
            '--sleep' => 0,
            '--memory' => 1024,
            '--quiet' => true,
        ]);

        self::assertSame(0, $firstExitCode, Artisan::output());
        self::assertSame(0, $remainingExitCode, Artisan::output());
        self::assertSame(0, $idleExitCode, Artisan::output());
        self::assertSame(0, DB::table('jobs')->count());
        self::assertSame(
            ['erster-job', 'zweiter-job'],
            DB::table('queue_worker_probe')->orderBy('id')->pluck('marker')->all()
        );
    }
}
