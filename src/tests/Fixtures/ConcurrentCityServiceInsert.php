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

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

$applicationRoot = dirname(__DIR__, 2);
require $applicationRoot.'/vendor/autoload.php';
/** @var Application $application Laravel application instance. */
$application = require $applicationRoot.'/bootstrap/app.php';
/** @var Kernel $kernel Console kernel used to bootstrap the test application. */
$kernel = $application->make(Kernel::class);
$kernel->bootstrap();

$cityId = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT);
$serviceId = filter_var($argv[2] ?? null, FILTER_VALIDATE_INT);
$readyPath = $argv[3] ?? null;
$startPath = $argv[4] ?? null;
if (! is_int($cityId) || ! is_int($serviceId) || ! is_string($readyPath) || ! is_string($startPath)) {
    fwrite(STDERR, "Invalid concurrent insert arguments.\n");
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
    fwrite(STDERR, "The concurrent insert start barrier timed out.\n");
    exit(4);
}

try {
    DB::table('city_service')->insert([
        'city_id' => $cityId,
        'service_id' => $serviceId,
    ]);
} catch (UniqueConstraintViolationException) {
    exit(10);
}
