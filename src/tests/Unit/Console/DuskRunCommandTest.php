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

namespace Tests\Unit\Console;

use App\Console\Commands\DuskRunCommand;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

class DuskRunCommandTest extends TestCase
{
    public function test_dusk_uses_an_isolated_sqlite_environment_without_an_env_file(): void
    {
        $method = new ReflectionMethod(DuskRunCommand::class, 'defaultDuskEnvironment');
        $method->setAccessible(true);

        /** @var array<string, string> $environment Isolierte Dusk-Umgebung aus der Reflexion. */
        $environment = $method->invoke(new DuskRunCommand);

        self::assertSame('dusk', $environment['APP_ENV']);
        self::assertSame('true', $environment['DUSK_ENABLED']);
        self::assertSame('base64:MTIzNDU2Nzg5MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTI=', $environment['APP_KEY']);
        self::assertSame('base64:MTIzNDU2Nzg5MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTI=', $environment['DATABASE_KEY']);
        self::assertSame('sqlite', $environment['DB_CONNECTION']);
        self::assertSame(dirname(__DIR__, 3).'/database/database.dusk.sqlite', $environment['DB_DATABASE']);
        self::assertSame('5000', $environment['DB_BUSY_TIMEOUT']);
        self::assertSame('WAL', $environment['DB_JOURNAL_MODE']);
        self::assertSame('1', $environment['PHP_CLI_SERVER_WORKERS']);
        self::assertSame('array', $environment['CACHE_STORE']);
        self::assertSame('file', $environment['SESSION_DRIVER']);
        self::assertSame('sync', $environment['QUEUE_CONNECTION']);
    }

    public function test_dusk_rejects_the_official_database(): void
    {
        $method = new ReflectionMethod(DuskRunCommand::class, 'validateDuskDatabase');
        $method->setAccessible(true);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Dusk benötigt die isolierte SQLite-Testdatenbank');

        $method->invoke(new DuskRunCommand, [
            'DB_CONNECTION' => 'mysql',
            'DB_DATABASE' => 'pfarrplaner',
        ]);
    }

    public function test_dusk_accepts_only_its_dedicated_sqlite_database(): void
    {
        $method = new ReflectionMethod(DuskRunCommand::class, 'validateDuskDatabase');
        $method->setAccessible(true);

        $method->invoke(new DuskRunCommand, [
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => dirname(__DIR__, 3).'/database/database.dusk.sqlite',
        ]);

        $this->expectNotToPerformAssertions();
    }

    public function test_dusk_restores_the_vite_hot_file_after_the_run(): void
    {
        $directory = sys_get_temp_dir().'/pfarrplaner-dusk-hot-'.bin2hex(random_bytes(8));
        self::assertTrue(mkdir($directory));
        $hotFile = $directory.'/hot';
        file_put_contents($hotFile, "http://localhost:5273\n");

        try {
            $command = new DuskRunCommandHotFileProbe($hotFile);
            $command->purgeHotFile();
            self::assertFileDoesNotExist($hotFile);

            $command->restoreHotFile();
            self::assertStringEqualsFile($hotFile, "http://localhost:5273\n");
        } finally {
            if (file_exists($hotFile)) {
                unlink($hotFile);
            }
            rmdir($directory);
        }
    }

    public function test_dusk_does_not_create_a_missing_vite_hot_file(): void
    {
        $directory = sys_get_temp_dir().'/pfarrplaner-dusk-hot-'.bin2hex(random_bytes(8));
        self::assertTrue(mkdir($directory));
        $hotFile = $directory.'/hot';

        try {
            $command = new DuskRunCommandHotFileProbe($hotFile);
            $command->purgeHotFile();
            $command->restoreHotFile();
            self::assertFileDoesNotExist($hotFile);
        } finally {
            if (file_exists($hotFile)) {
                unlink($hotFile);
            }
            rmdir($directory);
        }
    }

    public function test_dusk_keeps_a_vite_hot_file_recreated_during_the_run(): void
    {
        $directory = sys_get_temp_dir().'/pfarrplaner-dusk-hot-'.bin2hex(random_bytes(8));
        self::assertTrue(mkdir($directory));
        $hotFile = $directory.'/hot';
        file_put_contents($hotFile, "http://localhost:5273\n");

        try {
            $command = new DuskRunCommandHotFileProbe($hotFile);
            $command->purgeHotFile();
            file_put_contents($hotFile, "http://localhost:5999\n");

            $command->restoreHotFile();
            self::assertStringEqualsFile($hotFile, "http://localhost:5999\n");
        } finally {
            if (file_exists($hotFile)) {
                unlink($hotFile);
            }
            rmdir($directory);
        }
    }
}

class DuskRunCommandHotFileProbe extends DuskRunCommand
{
    public function __construct(private readonly string $hotFile)
    {
        parent::__construct();
    }

    protected function viteHotFile(): string
    {
        return $this->hotFile;
    }

    public function purgeHotFile(): void
    {
        $this->purgeViteHotFile();
    }

    public function restoreHotFile(): void
    {
        $this->restoreViteHotFile();
    }
}
