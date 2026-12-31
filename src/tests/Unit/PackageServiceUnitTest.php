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

namespace Tests\Unit;

use App\Services\PackageService;
use App\Services\UpdateService;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * Prüft unveränderliche Build-Metadaten und ihre Trennung von der Laufzeitumgebung.
 */
class PackageServiceUnitTest extends TestCase
{
    /** @var array<string, string|false> */
    private array $originalEnv = [];

    protected function tearDown(): void
    {
        foreach ($this->originalEnv as $key => $value) {
            if ($value === false) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);
            } else {
                putenv($key.'='.$value);
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }
        parent::tearDown();
    }

    private function setEnv(string $key, string $value): void
    {
        if (! array_key_exists($key, $this->originalEnv)) {
            $this->originalEnv[$key] = getenv($key);
        }
        putenv($key.'='.$value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }

    public function test_info_uses_immutable_build_metadata_and_separate_runtime_environment(): void
    {
        $this->setEnv('PFARRPLANER_VERSION', '3.1.2');
        $this->setEnv('PFARRPLANER_COMMIT', 'abcdef1234567890');
        $this->setEnv('PFARRPLANER_RELEASE_DATE', '2027-01-15T12:00:00Z');
        $this->setEnv('PFARRPLANER_VERSION_SCHEME', 'semver');

        $info = PackageService::info();

        self::assertSame('3.1.2', $info['version']);
        self::assertSame('3.1.2', $info['buildVersion']);
        self::assertSame('abcdef1234567890', $info['commit']);
        self::assertSame('semver', $info['versionScheme']);
        self::assertInstanceOf(Carbon::class, $info['releaseDate']);
        self::assertSame('15.01.2027', $info['releaseDate']->format('d.m.Y'));
        self::assertSame(app()->environment(), $info['runtimeEnvironment']);
        self::assertStringNotContainsString((string) app()->environment(), $info['buildVersion']);
    }

    public function test_update_service_prefers_build_commit_over_git(): void
    {
        $this->setEnv('PFARRPLANER_COMMIT', '1234567890abcdef');

        self::assertSame('1234567890abcdef', (new UpdateService)->currentCommit());
    }

    public function test_version_scheme_is_derived_when_missing(): void
    {
        $this->setEnv('PFARRPLANER_VERSION', '2026.26.4');
        $this->setEnv('PFARRPLANER_VERSION_SCHEME', '');
        $this->setEnv('PFARRPLANER_RELEASE_DATE', '');
        $this->setEnv('PFARRPLANER_COMMIT', '');

        $info = PackageService::info();

        self::assertSame('calver', $info['versionScheme']);
        self::assertSame('2026.26.4', $info['version']);
    }
}
