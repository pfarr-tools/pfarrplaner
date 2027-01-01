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

namespace App\Console\Commands;

use Dotenv\Exception\InvalidPathException;
use Dotenv\Parser\Entry;
use Dotenv\Parser\Parser;
use Dotenv\Store\StoreBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Env;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Process;

/**
 * Run the isolated PHP, JavaScript, and browser test suites.
 */
class TestCommand extends Command
{
    protected $signature = 'test
        {testPath? : Optional PHPUnit test file or directory}
        {--without-tty : Disable output to TTY}
        {--compact : Indicates whether the compact printer should be used}
        {--coverage : Indicates whether code coverage information should be collected}
        {--filter= : Run only tests matching the PHPUnit filter expression}
        {--min= : Indicates the minimum threshold enforcement for code coverage}
        {--p|parallel : Indicates if the tests should run in parallel}
        {--profile : Lists top 10 slowest tests}
        {--recreate-databases : Indicates if the test databases should be re-created}
        {--drop-databases : Indicates if the test databases should be dropped}
        {--without-databases : Indicates if database configuration should be performed}
        {--without-cache : Indicates if cache configuration should be performed}
        {--no-js : Skip JavaScript (vitest) tests}
        {--no-browser : Skip browser (Dusk) tests}
    ';

    protected $description = 'Run the application tests (PHPUnit, JavaScript, and browser)';

    /**
     * Configure the custom test runner to allow additional PHPUnit options.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
        $this->ignoreValidationErrors();
    }

    /**
     * Run the requested test suites and preserve the highest failure status.
     *
     * @return int Process exit status.
     */
    public function handle(): int
    {
        $exitCode = 0;

        $exitCode = max($exitCode, $this->runPhpUnit());
        $this->repairQueryLogPermissions();

        if (! $this->option('no-js')) {
            $exitCode = max($exitCode, $this->runVitest());
        }

        if (! $this->option('no-browser')) {
            $exitCode = max($exitCode, $this->runDusk());
        }

        return $exitCode;
    }

    /**
     * Keep the query log writable for the following test process, especially Dusk.
     *
     * PHPUnit may recreate the mounted file as root with the default 0644 mode.
     * The web container's PHP-FPM worker must still be able to append to it.
     */
    protected function repairQueryLogPermissions(): void
    {
        $file = storage_path('logs/query.log');

        if (is_file($file)) {
            @chmod($file, 0666);
        }
    }

    /**
     * Remove every variable name that appears in the project's .env file.
     *
     * Die Bereinigung arbeitet namensbasiert: Sie liest die Schlüsselnamen aus
     * der Projekt-`.env` und ruft `Env::getRepository()->clear($name)` für
     * jeden Namen auf. Laravel verwendet ein immutables Repository; `clear()`
     * entfernt deshalb nur Werte, die zuvor aus `.env` geladen wurden. Extern
     * gesetzte Variablen mit denselben Namen (etwa `APP_ENV`,
     * `DB_CONNECTION` oder `DB_DATABASE`) bleiben erhalten (`clear()` liefert
     * dort `false`) und werden erst durch die explizite Kindumgebung von
     * `phpUnitEnvironment()` beziehungsweise die `force="true"`-Werte in
     * `phpunit.xml` überschrieben.
     */
    protected function clearEnv(): void
    {
        $vars = $this->envVarsFromFile(
            $this->laravel->environmentPath(),
            $this->laravel->environmentFile()
        );

        $repository = Env::getRepository();

        foreach ($vars as $name) {
            $repository->clear($name);
        }
    }

    /**
     * @return string[]
     */
    protected function envVarsFromFile(string $path, string $file): array
    {
        try {
            $content = StoreBuilder::createWithNoNames()
                ->addPath($path)
                ->addName($file)
                ->make()
                ->read();
        } catch (InvalidPathException) {
            return [];
        }

        return array_map(
            fn (Entry $entry) => $entry->getName(),
            (new Parser)->parse($content)
        );
    }

    /**
     * Baut die explizite Umgebung für den PHPUnit-Kindprozess.
     *
     * Reguläre Testläufe erhalten immer SQLite im Speicher. Nur die vollständig
     * isolierte MariaDB-Testumgebung mit festem Host, festem Port, festem
     * Datenbanknamen und festem Testbenutzer wird unverändert weitergegeben.
     *
     * @return array<string, string> Zusätzliche oder überschreibende Umgebungswerte.
     */
    protected function phpUnitEnvironment(): array
    {
        $environment = ['COLLISION_PRINTER' => 'DefaultPrinter'];

        if ($this->usesExplicitMariaDbTestEnvironment()) {
            foreach ([
                'APP_ENV',
                'DB_CONNECTION',
                'DB_HOST',
                'DB_PORT',
                'DB_DATABASE',
                'DB_USERNAME',
                'DB_PASSWORD',
            ] as $key) {
                $value = $this->environmentValue($key);
                if ($value !== null) {
                    $environment[$key] = $value;
                }
            }

            return $environment;
        }

        return array_merge($environment, [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
        ]);
    }

    /**
     * Erkennt ausschließlich die streng begrenzte, isolierte MariaDB-Testumgebung.
     */
    protected function usesExplicitMariaDbTestEnvironment(): bool
    {
        return $this->environmentValue('APP_ENV') === 'testing'
            && $this->environmentValue('DB_CONNECTION') === 'mysql'
            && $this->environmentValue('DB_HOST') === 'mariadb'
            && $this->environmentValue('DB_PORT') === '3306'
            && $this->environmentValue('DB_DATABASE') === 'pfarrplaner_mariadb_test'
            && $this->environmentValue('DB_USERNAME') === 'pfarrplaner_test';
    }

    /**
     * Liest eine Umgebungsvariable aus getenv() oder $_ENV.
     */
    private function environmentValue(string $key): ?string
    {
        $value = getenv($key);
        if (is_string($value)) {
            return $value;
        }

        $fromEnvironment = $_ENV[$key] ?? null;

        return is_string($fromEnvironment) ? $fromEnvironment : null;
    }

    /**
     * Run PHPUnit with the configured options, including an optional test filter.
     *
     * Die Datenbankwerte werden nach `clearEnv()` explizit als Kindumgebung
     * gesetzt: standardmäßig `APP_ENV=testing`, `DB_CONNECTION=sqlite` und
     * `DB_DATABASE=:memory:`; nur die streng geprüfte isolierte
     * MariaDB-Testumgebung behält ihre Werte. Weitere Testwerte erzwingt
     * `phpunit.xml` mit `force="true"`.
     *
     * @return int PHPUnit process exit status.
     */
    protected function runPhpUnit(): int
    {
        $this->newLine();
        $this->line('<fg=yellow;options=bold>  PHPUnit Tests</>');
        $this->newLine();

        $processEnvironment = $this->phpUnitEnvironment();
        $this->clearEnv();

        $phpunit = base_path('vendor/phpunit/phpunit/phpunit');
        $config = file_exists(base_path('phpunit.xml'))
            ? base_path('phpunit.xml')
            : base_path('phpunit.xml.dist');

        $phpunitArguments = [PHP_BINARY, $phpunit, '--configuration='.$config, '--no-output'];
        $testPath = $this->argument('testPath');
        if ($testPath !== null && $testPath !== '') {
            $phpunitArguments[] = $testPath;
        }

        $filter = $this->option('filter');
        if ($filter !== null && $filter !== '') {
            $phpunitArguments[] = '--filter='.$filter;
        }

        $process = (new Process(
            $phpunitArguments,
            null,
            $processEnvironment,
        ))->setTimeout(null);

        try {
            $process->setTty(! $this->option('without-tty'));
        } catch (\RuntimeException) {
            // TTY not supported — ignore
        }

        try {
            return $process->run(fn (string $type, string $line) => $this->output->write($line));
        } catch (ProcessSignaledException $e) {
            if (extension_loaded('pcntl') && $e->getSignal() !== SIGINT) {
                throw $e;
            }

            return 0;
        }
    }

    /**
     * Run the JavaScript test suite.
     *
     * @return int Vitest process exit status.
     */
    protected function runVitest(): int
    {
        $this->newLine();
        $this->line('<fg=yellow;options=bold>  JavaScript Tests (Vitest)</>');
        $this->newLine();

        $process = (new Process(
            ['npm', 'run', 'test:js:run'],
            base_path(),
        ))->setTimeout(null);

        try {
            $process->setTty(! $this->option('without-tty'));
        } catch (\RuntimeException) {
            // TTY not supported — ignore
        }

        try {
            return $process->run(fn (string $type, string $line) => $this->output->write($line));
        } catch (ProcessSignaledException $e) {
            if (extension_loaded('pcntl') && $e->getSignal() !== SIGINT) {
                throw $e;
            }

            return 0;
        }
    }

    /**
     * Run the browser test suite.
     *
     * @return int Dusk process exit status.
     */
    protected function runDusk(): int
    {
        $this->newLine();
        $this->line('<fg=yellow;options=bold>  Browser Tests (Dusk)</>');
        $this->newLine();

        $args = ['--without-tty' => $this->option('without-tty')];

        return (int) $this->call('dusk:run', $args);
    }
}
