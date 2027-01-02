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

use App\GraphQL\Auth\OAuthClientService;
use App\GraphQL\Auth\OAuthError;
use App\GraphQL\Auth\OAuthTokenService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;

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
