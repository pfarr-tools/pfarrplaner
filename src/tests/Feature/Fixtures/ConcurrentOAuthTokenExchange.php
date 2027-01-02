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

use App\GraphQL\Auth\GraphqlAuthContext;
use App\GraphQL\Auth\GraphqlRateLimiter;
use App\GraphQL\Auth\OAuthClientService;
use App\GraphQL\Auth\OAuthError;
use App\GraphQL\Auth\OAuthTokenService;
use App\Models\OAuthClient;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;

$applicationRoot = dirname(__DIR__, 3);
require $applicationRoot.'/vendor/autoload.php';
/** @var Application $application Laravel-Anwendung. */
$application = require $applicationRoot.'/bootstrap/app.php';
/** @var Kernel $kernel Konsolen-Kernel für den isolierten Testlauf. */
$kernel = $application->make(Kernel::class);
$kernel->bootstrap();

$configPath = $argv[1] ?? null;
$readyPath = $argv[2] ?? null;
$startPath = $argv[3] ?? null;
if (! is_string($configPath) || ! is_file($configPath)
    || ! is_string($readyPath) || ! is_string($startPath)) {
    fwrite(STDERR, "Invalid concurrent OAuth arguments.\n");
    exit(2);
}
$config = json_decode((string) file_get_contents($configPath), true);
if (! is_array($config)
    || ! is_string($config['mode'] ?? null)
    || ! is_string($config['client_id'] ?? null)) {
    fwrite(STDERR, "Invalid concurrent OAuth configuration.\n");
    exit(2);
}

if ($config['mode'] === 'rate_limit') {
    if (! is_string($config['cache_path'] ?? null)
        || $config['cache_path'] === ''
        || ! is_string($config['cache_prefix'] ?? null)
        || $config['cache_prefix'] === '') {
        fwrite(STDERR, "Invalid concurrent rate limit cache configuration.\n");
        exit(2);
    }
    config([
        'cache.default' => 'file',
        'cache.stores.file.path' => $config['cache_path'],
        'cache.prefix' => $config['cache_prefix'],
    ]);
    Facade::clearResolvedInstances();
    app()->forgetInstance(RateLimiter::class);
    app()->forgetInstance('cache.store');
    app('cache')->purge('file');
}

DB::connection()->getPdo();
if (file_put_contents($readyPath, 'ready', LOCK_EX) === false) {
    fwrite(STDERR, "Could not create worker readiness marker.\n");
    exit(3);
}

$deadline = microtime(true) + 20;
while (! is_file($startPath) && microtime(true) < $deadline) {
    usleep(10_000);
}
if (! is_file($startPath)) {
    fwrite(STDERR, "The concurrent OAuth start barrier timed out.\n");
    exit(4);
}

try {
    if ($config['mode'] === 'rate_limit') {
        $limit = $config['limit'] ?? null;
        $cost = $config['cost'] ?? null;
        if (! is_numeric($limit) || ! is_numeric($cost)) {
            fwrite(STDERR, "Invalid concurrent rate limit values.\n");
            exit(2);
        }
        config(['graphql.limits.rate_limit_max_cost' => (int) $limit]);
        $auth = new GraphqlAuthContext(
            'personal_access',
            1,
            null,
            new OAuthClient(['client_id' => $config['client_id']]),
            null,
            [],
        );
        $result = app(GraphqlRateLimiter::class)->consume($auth, (int) $cost);
        exit(($result['limited'] ?? true) ? 10 : 0);
    }
    $tokens = app(OAuthTokenService::class);
    if ($config['mode'] === 'code') {
        $tokens->exchangeAuthorizationCode(
            $config['client_id'],
            null,
            is_string($config['code'] ?? null) ? $config['code'] : null,
            is_string($config['redirect_uri'] ?? null) ? $config['redirect_uri'] : null,
            is_string($config['verifier'] ?? null) ? $config['verifier'] : null,
            OAuthClientService::AUTH_METHOD_NONE,
        );
    } elseif ($config['mode'] === 'refresh') {
        $tokens->refresh(
            $config['client_id'],
            null,
            is_string($config['refresh_token'] ?? null) ? $config['refresh_token'] : null,
            null,
            OAuthClientService::AUTH_METHOD_NONE,
        );
    } else {
        fwrite(STDERR, "Unsupported concurrent OAuth mode.\n");
        exit(2);
    }
} catch (OAuthError) {
    exit(10);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage()."\n");
    exit(2);
}
