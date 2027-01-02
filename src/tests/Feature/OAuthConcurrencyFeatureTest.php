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

use App\GraphQL\Auth\AuthorizationRequestData;
use App\GraphQL\Auth\GraphqlScope;
use App\GraphQL\Auth\OAuthAuthorizationService;
use App\GraphQL\Auth\OAuthClientService;
use App\GraphQL\Auth\OAuthTokenService;
use App\Models\OAuthAccessToken;
use App\Models\OAuthClient;
use App\Models\OAuthRefreshToken;
use App\Models\People\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\CreatesApplication;

/**
 * Prüft die atomare Einlösung von OAuth-Codes und Refresh-Tokens unter MariaDB-Nebenläufigkeit.
 */
final class OAuthConcurrencyFeatureTest extends BaseTestCase
{
    use CreatesApplication;

    /**
     * Verhindert, dass der Test eine Entwicklungs- oder Produktionsdatenbank migriert.
     */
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

    public function test_parallel_authorization_code_exchange_issues_tokens_only_once(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Der Nebenläufigkeitstest benötigt die isolierte MariaDB-Testumgebung.');
        }

        $this->assertSame('pfarrplaner_mariadb_test', DB::connection()->getDatabaseName());
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => RoleSeeder::class]);
        [$user, $client, $redirectUri] = $this->oauthRaceFixture();
        $verifier = $this->verifier();
        $code = app(OAuthAuthorizationService::class)->issueCode(
            new AuthorizationRequestData(
                client: $client,
                redirectUri: $redirectUri,
                scopes: [GraphqlScope::CALENDARS_READ->value],
                state: 'race-state',
                codeChallenge: $this->challenge($verifier),
                codeChallengeMethod: 'S256',
            ),
            $user,
        );

        $exitCodes = $this->runWorkers([
            'mode' => 'code',
            'client_id' => $client->client_id,
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'verifier' => $verifier,
        ]);

        sort($exitCodes);
        self::assertSame([0, 10], $exitCodes);
        self::assertSame(1, OAuthAccessToken::query()->count());
        self::assertSame(1, OAuthRefreshToken::query()->count());
        self::assertNotNull(DB::table('oauth_authorization_codes')->value('used_at'));
    }

    public function test_parallel_refresh_rotation_issues_tokens_only_once_and_revokes_the_family(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Der Nebenläufigkeitstest benötigt die isolierte MariaDB-Testumgebung.');
        }

        $this->assertSame('pfarrplaner_mariadb_test', DB::connection()->getDatabaseName());
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => RoleSeeder::class]);
        [$user, $client, $redirectUri] = $this->oauthRaceFixture();
        $verifier = $this->verifier();
        $code = app(OAuthAuthorizationService::class)->issueCode(
            new AuthorizationRequestData(
                client: $client,
                redirectUri: $redirectUri,
                scopes: [GraphqlScope::CALENDARS_READ->value],
                state: 'race-state',
                codeChallenge: $this->challenge($verifier),
                codeChallengeMethod: 'S256',
            ),
            $user,
        );
        $tokens = app(OAuthTokenService::class)->exchangeAuthorizationCode(
            $client->client_id,
            null,
            $code,
            $redirectUri,
            $verifier,
            OAuthClientService::AUTH_METHOD_NONE,
        );
        self::assertIsString($tokens->refreshToken);

        $exitCodes = $this->runWorkers([
            'mode' => 'refresh',
            'client_id' => $client->client_id,
            'refresh_token' => $tokens->refreshToken,
        ]);

        sort($exitCodes);
        self::assertSame([0, 10], $exitCodes);
        self::assertSame(2, OAuthAccessToken::query()->count());
        self::assertSame(2, OAuthRefreshToken::query()->count());
        self::assertSame(0, OAuthAccessToken::query()->whereNull('revoked_at')->count());
        self::assertSame(0, OAuthRefreshToken::query()->whereNull('revoked_at')->count());
    }

    public function test_parallel_rate_limit_consumption_is_atomic(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Der Nebenläufigkeitstest benötigt die isolierte MariaDB-Testumgebung.');
        }

        $cacheDirectory = sys_get_temp_dir().'/pfarrplaner-rate-cache-'.bin2hex(random_bytes(8));
        self::assertTrue(mkdir($cacheDirectory, 0700));
        try {
            $exitCodes = $this->runWorkers([
                'mode' => 'rate_limit',
                'client_id' => 'rate-limit-race-client',
                'cache_path' => $cacheDirectory,
                'cache_prefix' => 'graphql-rate-race-'.bin2hex(random_bytes(4)),
                'limit' => 2,
                'cost' => 1,
            ], 4);
        } finally {
            File::deleteDirectory($cacheDirectory);
        }

        sort($exitCodes);
        self::assertSame([0, 0, 10, 10], $exitCodes);
    }

    /**
     * Erstellt Benutzer, öffentlichen Client und Redirect-URI für den Race-Test.
     *
     * @return array{0: User, 1: OAuthClient, 2: string}
     */
    private function oauthRaceFixture(): array
    {
        $user = User::factory()->create(['is_official_user' => true, 'is_locked' => false]);
        $redirectUri = 'https://client.example/cb';
        $client = app(OAuthClientService::class)->registerUserClient(
            $user,
            'Race-Client',
            [$redirectUri],
            [GraphqlScope::CALENDARS_READ->value],
        )->client;

        return [$user, $client, $redirectUri];
    }

    /**
     * Startet zwei PHP-Prozesse mit gemeinsamer Startbarriere.
     *
     * @param  array<string, mixed>  $config  Worker-Konfiguration.
     * @param  int  $workerCount  Anzahl gleichzeitig gestarteter Prozesse.
     * @return list<int> Exit-Codes aller Prozesse.
     */
    private function runWorkers(array $config, int $workerCount = 2): array
    {
        $directory = sys_get_temp_dir().'/pfarrplaner-oauth-race-'.bin2hex(random_bytes(8));
        self::assertTrue(mkdir($directory, 0700));
        $configPath = $directory.'/config.json';
        $startPath = $directory.'/start';
        self::assertNotFalse(file_put_contents($configPath, json_encode($config, JSON_THROW_ON_ERROR)));

        /** @var list<Process> $workers */
        $workers = [];
        try {
            for ($workerIndex = 0; $workerIndex < $workerCount; $workerIndex++) {
                $worker = new Process([
                    PHP_BINARY,
                    base_path('tests/Feature/Fixtures/ConcurrentOAuthTokenExchange.php'),
                    $configPath,
                    $directory.'/ready-'.$workerIndex,
                    $startPath,
                ], base_path());
                $worker->setTimeout(30);
                $worker->start();
                $workers[] = $worker;
            }
            $readyPaths = [];
            for ($readyIndex = 0; $readyIndex < $workerCount; $readyIndex++) {
                $readyPaths[] = $directory.'/ready-'.$readyIndex;
            }
            $deadline = microtime(true) + 15;
            while (count(array_filter($readyPaths, 'is_file')) !== count($readyPaths)
                && microtime(true) < $deadline) {
                foreach ($workers as $worker) {
                    if (! $worker->isRunning()) {
                        $this->fail('Ein OAuth-Race-Prozess endete vor der Startbarriere: '.$worker->getErrorOutput());
                    }
                }
                usleep(10_000);
            }
            $this->assertCount(count($readyPaths), array_filter($readyPaths, 'is_file'));
            self::assertNotFalse(touch($startPath));
            $exitCodes = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $exitCodes[] = (int) $worker->getExitCode();
            }
            $output = implode("\n", array_map(
                static fn (Process $worker): string => $worker->getOutput().$worker->getErrorOutput(),
                $workers,
            ));
            self::assertSame([], array_filter($exitCodes, static fn (int $code): bool => $code !== 0 && $code !== 10), $output);

            return $exitCodes;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(1);
                }
            }
            File::deleteDirectory($directory);
        }
    }

    /**
     * Erzeugt einen zufälligen PKCE-Verifier.
     */
    private function verifier(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
    }

    /**
     * Berechnet die S256-Code-Challenge.
     */
    private function challenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }
}
