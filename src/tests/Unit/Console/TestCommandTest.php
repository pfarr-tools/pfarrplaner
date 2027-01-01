<?php

namespace Tests\Unit\Console;

use App\Console\Commands\TestCommand;
use App\Services\QueryLogService;
use Dotenv\Dotenv;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\File;
use ReflectionMethod;
use ReflectionProperty;
use SimpleXMLElement;
use Tests\TestCase;

class TestCommandTest extends TestCase
{
    /**
     * The safe test command must recognize PHPUnit's focused test filter.
     */
    public function test_filter_option_is_available_on_the_safe_test_command(): void
    {
        $command = new TestCommand;

        $this->assertTrue($command->getDefinition()->hasOption('filter'));
    }

    /** The safe test command must accept a focused test file or directory. */
    public function test_test_path_argument_is_available_on_the_safe_test_command(): void
    {
        $command = new TestCommand;

        $this->assertTrue($command->getDefinition()->hasArgument('testPath'));
    }

    /** PHPUnit must never write its in-memory permission cache to the shared Redis store. */
    public function test_phpunit_configuration_forces_isolated_array_cache(): void
    {
        $configuration = new SimpleXMLElement((string) file_get_contents(base_path('phpunit.xml')));

        $cacheStore = null;
        foreach ($configuration->php->env as $env) {
            if ((string) $env['name'] === 'CACHE_STORE') {
                $cacheStore = $env;
            }
        }

        $this->assertNotNull($cacheStore);
        $this->assertSame('array', (string) $cacheStore['value']);
        $this->assertSame('true', (string) $cacheStore['force']);
    }

    /**
     * PHPUnit muss die übrigen Isolationswerte erzwingen, ohne die Datenbankwahl der MariaDB-Umgebung zu überschreiben.
     */
    public function test_phpunit_configuration_forces_isolation_without_overriding_database_environment(): void
    {
        $configuration = new SimpleXMLElement((string) file_get_contents(base_path('phpunit.xml')));
        $forced = [
            'APP_ENV' => 'testing',
            'CACHE_STORE' => 'array',
            'CACHE_DRIVER' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
        ];
        $databaseDefaults = [
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
        ];
        $actualForced = [];
        $actualDatabase = [];

        foreach ($configuration->php->env as $env) {
            $name = (string) $env['name'];
            if (array_key_exists($name, $forced)) {
                $actualForced[$name] = (string) $env['value'];
                $this->assertSame('true', (string) $env['force'], $name.' muss force="true" setzen.');
            }
            if (array_key_exists($name, $databaseDefaults)) {
                $actualDatabase[$name] = (string) $env['value'];
                $this->assertNotSame('true', (string) $env['force'], $name.' darf die MariaDB-Umgebung nicht überschreiben.');
            }
        }

        ksort($forced);
        ksort($actualForced);
        $this->assertSame($forced, $actualForced);
        $this->assertSame($databaseDefaults, $actualDatabase);
    }

    /**
     * Reguläre Testläufe müssen SQLite im Speicher auch bei einer Dev-Datenbank in der Umgebung erzwingen.
     */
    public function test_phpunit_environment_forces_sqlite_for_regular_test_runs(): void
    {
        $this->withEnvironment([
            'APP_ENV' => 'local',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => 'mariadb',
            'DB_PORT' => '3306',
            'DB_DATABASE' => 'pfarrplaner',
            'DB_USERNAME' => 'pfarrplaner',
        ], function (): void {
            $environment = $this->phpUnitEnvironment();

            $this->assertSame('testing', $environment['APP_ENV']);
            $this->assertSame('sqlite', $environment['DB_CONNECTION']);
            $this->assertSame(':memory:', $environment['DB_DATABASE']);
        });
    }

    /**
     * clearEnv entfernt nur aus .env geladene Werte; extern gesetzte Werte bleiben erhalten.
     */
    public function test_clear_env_only_removes_dotenv_loaded_values(): void
    {
        $loadedKey = 'PFARRPLANER_TEST_DOTENV_LOADED';
        $externalKey = 'PFARRPLANER_TEST_EXTERNAL_KEPT';
        $directory = sys_get_temp_dir().'/pfarrplaner-test-command-env-'.bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($directory, 0700));
        $previousPath = $this->app->environmentPath();
        $previousFile = $this->app->environmentFile();
        $originalLoaded = [getenv($loadedKey), $_ENV[$loadedKey] ?? null, $_SERVER[$loadedKey] ?? null];
        $originalExternal = [getenv($externalKey), $_ENV[$externalKey] ?? null, $_SERVER[$externalKey] ?? null];

        try {
            putenv($loadedKey);
            unset($_ENV[$loadedKey], $_SERVER[$loadedKey]);
            putenv($externalKey.'=from-process');
            $_ENV[$externalKey] = 'from-process';
            $_SERVER[$externalKey] = 'from-process';
            $this->assertNotFalse(file_put_contents(
                $directory.'/.env.test',
                $loadedKey."=from-file\n".$externalKey."=from-file\n"
            ));
            $this->app->useEnvironmentPath($directory);
            $this->app->loadEnvironmentFrom('.env.test');
            Dotenv::create(Env::getRepository(), $directory, '.env.test')->safeLoad();
            $this->assertSame('from-file', Env::get($loadedKey));
            $this->assertSame('from-process', Env::get($externalKey));

            $command = new TestCommand;
            $command->setLaravel($this->app);
            $method = new ReflectionMethod(TestCommand::class, 'clearEnv');
            $method->setAccessible(true);
            $method->invoke($command);

            $this->assertNull(Env::get($loadedKey));
            $this->assertFalse(getenv($loadedKey));
            $this->assertSame('from-process', Env::get($externalKey));
            $this->assertSame('from-process', getenv($externalKey));
        } finally {
            $this->app->useEnvironmentPath($previousPath);
            $this->app->loadEnvironmentFrom($previousFile);
            Env::getRepository()->clear($loadedKey);
            $this->restoreEnvironmentVariable($loadedKey, $originalLoaded);
            $this->restoreEnvironmentVariable($externalKey, $originalExternal);
            File::deleteDirectory($directory);
        }
    }

    /**
     * Die isolierte MariaDB-Testumgebung muss ihre Datenbankwerte an PHPUnit weitergeben.
     */
    public function test_phpunit_environment_preserves_isolated_mariadb_test_database(): void
    {
        $this->withEnvironment([
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => 'mariadb',
            'DB_PORT' => '3306',
            'DB_DATABASE' => 'pfarrplaner_mariadb_test',
            'DB_USERNAME' => 'pfarrplaner_test',
            'DB_PASSWORD' => 'mariadb_test_password',
        ], function (): void {
            $environment = $this->phpUnitEnvironment();

            $this->assertSame('testing', $environment['APP_ENV']);
            $this->assertSame('mysql', $environment['DB_CONNECTION']);
            $this->assertSame('mariadb', $environment['DB_HOST']);
            $this->assertSame('pfarrplaner_mariadb_test', $environment['DB_DATABASE']);
            $this->assertSame('pfarrplaner_test', $environment['DB_USERNAME']);
            $this->assertSame('mariadb_test_password', $environment['DB_PASSWORD']);
        });
    }

    public function test_query_log_permissions_are_restored_before_following_test_suites(): void
    {
        $originalStoragePath = $this->app->storagePath();
        $temporaryStoragePath = sys_get_temp_dir().'/pfarrplaner-query-log-'.uniqid('', true);
        $logFileProperty = new ReflectionProperty(QueryLogService::class, 'logFile');
        $originalLogFile = $logFileProperty->getValue();

        try {
            $this->app->useStoragePath($temporaryStoragePath);
            $logFileProperty->setValue(null, '');

            $file = QueryLogService::file();
            File::ensureDirectoryExists(dirname($file));
            File::put($file, '');
            chmod($file, 0644);

            $method = new ReflectionMethod(TestCommand::class, 'repairQueryLogPermissions');
            $method->setAccessible(true);
            $method->invoke(new TestCommand);
            clearstatcache(true, $file);

            $this->assertSame(0666, fileperms($file) & 0777);
        } finally {
            $this->app->useStoragePath($originalStoragePath);
            $logFileProperty->setValue(null, $originalLogFile);
            File::deleteDirectory($temporaryStoragePath);
        }
    }

    /**
     * Führt eine Prüfung mit gesetzten Umgebungswerten aus und stellt sie danach wieder her.
     *
     * @param  array<string, string>  $values  Gewünschte Umgebungswerte.
     * @param  \Closure(): void  $assertion  Prüfung innerhalb der gesetzten Umgebung.
     */
    private function withEnvironment(array $values, \Closure $assertion): void
    {
        $keys = [
            'APP_ENV',
            'DB_CONNECTION',
            'DB_HOST',
            'DB_PORT',
            'DB_DATABASE',
            'DB_USERNAME',
            'DB_PASSWORD',
        ];
        /** @var array<string, array{string|false, mixed, mixed}> $original */
        $original = [];
        foreach ($keys as $key) {
            $original[$key] = [getenv($key), $_ENV[$key] ?? null, $_SERVER[$key] ?? null];
        }

        try {
            foreach ($values as $key => $value) {
                putenv($key.'='.$value);
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
            $assertion();
        } finally {
            foreach ($original as $key => [$environmentValue, $envArrayValue, $serverValue]) {
                if ($environmentValue === false) {
                    putenv($key);
                } else {
                    putenv($key.'='.$environmentValue);
                }
                if (is_string($envArrayValue)) {
                    $_ENV[$key] = $envArrayValue;
                } else {
                    unset($_ENV[$key]);
                }
                if (is_string($serverValue)) {
                    $_SERVER[$key] = $serverValue;
                } else {
                    unset($_SERVER[$key]);
                }
            }
        }
    }

    /**
     * Stellt einen Umgebungswert in getenv(), $_ENV und $_SERVER wieder her.
     *
     * @param  array{0: string|false, 1: mixed, 2: mixed}  $original  Ursprünglicher Zustand.
     */
    private function restoreEnvironmentVariable(string $key, array $original): void
    {
        [$environmentValue, $envArrayValue, $serverValue] = $original;
        if ($environmentValue === false) {
            putenv($key);
        } else {
            putenv($key.'='.$environmentValue);
        }
        if (is_string($envArrayValue)) {
            $_ENV[$key] = $envArrayValue;
        } else {
            unset($_ENV[$key]);
        }
        if (is_string($serverValue)) {
            $_SERVER[$key] = $serverValue;
        } else {
            unset($_SERVER[$key]);
        }
    }

    /**
     * Liefert die von TestCommand für PHPUnit erzeugte Kindumgebung.
     *
     * @return array<string, string>
     */
    private function phpUnitEnvironment(): array
    {
        $method = new ReflectionMethod(TestCommand::class, 'phpUnitEnvironment');
        $method->setAccessible(true);
        $result = $method->invoke(new TestCommand);
        $this->assertIsArray($result);

        $environment = [];
        foreach ($result as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $environment[$key] = $value;
            }
        }

        return $environment;
    }
}
