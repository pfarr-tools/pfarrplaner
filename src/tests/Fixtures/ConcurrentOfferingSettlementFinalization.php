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

use App\Models\OfferingSettlement;
use App\Models\Service;
use App\Services\OfferingSettlementFinalizer;
use App\Services\OfferingSignatureService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Storage;

$applicationRoot = dirname(__DIR__, 2);
require $applicationRoot.'/vendor/autoload.php';
/** @var Application $application Laravel application instance. */
$application = require $applicationRoot.'/bootstrap/app.php';
/** @var Kernel $kernel Console kernel used to bootstrap the test application. */
$kernel = $application->make(Kernel::class);
$kernel->bootstrap();

$serviceId = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT);
$readyPath = $argv[2] ?? null;
$startPath = $argv[3] ?? null;
$storageRoot = $argv[4] ?? null;
if (! is_int($serviceId) || ! is_string($readyPath) || ! is_string($startPath) || ! is_string($storageRoot)) {
    fwrite(STDERR, "Invalid concurrent finalization arguments.\n");
    exit(2);
}

config([
    'filesystems.default' => 'local',
    'filesystems.disks.local.root' => $storageRoot,
]);
Storage::forgetDisk('local');
if (! mkdir($storageRoot, 0700, true)) {
    fwrite(STDERR, "Could not create worker storage directory.\n");
    exit(3);
}

$service = Service::query()->findOrFail($serviceId);
if (file_put_contents($readyPath, 'ready', LOCK_EX) === false) {
    fwrite(STDERR, "Could not create worker readiness marker.\n");
    exit(4);
}

$deadline = microtime(true) + 30;
while (! is_file($startPath) && microtime(true) < $deadline) {
    usleep(10_000);
}
if (! is_file($startPath)) {
    fwrite(STDERR, "The concurrent finalization start barrier timed out.\n");
    exit(5);
}

try {
    $finalizer = new OfferingSettlementFinalizer(
        app(OfferingSignatureService::class),
        static fn (Service $service, OfferingSettlement $settlement): string => 'concurrent-test-pdf-'.$settlement->id,
    );
    $settlement = $finalizer->finalize($service, [
        ['name' => 'Anna', 'image' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='],
        ['name' => 'Bernd', 'image' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='],
    ]);

    fwrite(STDOUT, (string) $settlement->id);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage()."\n");
    exit(10);
}
