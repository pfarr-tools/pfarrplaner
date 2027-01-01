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

use App\Calendar\Data\RecurrenceOccurrence;
use App\Calendar\Services\RecurrenceMaterializationService;
use App\Models\Scopes\ServicesOnlyScope;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;

$applicationRoot = dirname(__DIR__, 2);
require $applicationRoot.'/vendor/autoload.php';
/** @var Application $application Laravel application instance. */
$application = require $applicationRoot.'/bootstrap/app.php';
/** @var Kernel $kernel Console kernel used to bootstrap the test application. */
$kernel = $application->make(Kernel::class);
$kernel->bootstrap();

$mode = $argv[1] ?? null;
$serviceId = filter_var($argv[2] ?? null, FILTER_VALIDATE_INT);
$recurrenceId = $argv[3] ?? null;
$startText = $argv[4] ?? null;
$endText = $argv[5] ?? null;
$readyPath = $argv[6] ?? null;
$startPath = $argv[7] ?? null;
if (! in_array($mode, ['ensure', 'sync'], true)
    || ! is_int($serviceId)
    || ! is_string($recurrenceId)
    || ! is_string($startText)
    || ! is_string($endText)
    || ! is_string($readyPath)
    || ! is_string($startPath)) {
    fwrite(STDERR, "Invalid concurrent materialization arguments.\n");
    exit(2);
}

DB::connection()->getPdo();
if (file_put_contents($readyPath, 'ready', LOCK_EX) === false) {
    fwrite(STDERR, "Could not create worker readiness marker.\n");
    exit(3);
}
$deadline = microtime(true) + 30;
while (! is_file($startPath) && microtime(true) < $deadline) {
    usleep(10_000);
}
if (! is_file($startPath)) {
    fwrite(STDERR, "The concurrent materialization start barrier timed out.\n");
    exit(4);
}

try {
    /** @var Service|null $service */
    $service = Service::withTrashed()
        ->withoutGlobalScope(ServicesOnlyScope::class)
        ->setEagerLoads([])
        ->find($serviceId);
    if (! $service instanceof Service) {
        throw new RuntimeException('Service fehlt.');
    }
    $materializer = app(RecurrenceMaterializationService::class);
    if ($mode === 'sync') {
        $count = $materializer->sync($service);
        fwrite(STDOUT, 'sync:'.$count);
        exit(0);
    }
    $start = CarbonImmutable::parse($startText, 'UTC');
    $end = CarbonImmutable::parse($endText, 'UTC');
    $occurrence = new RecurrenceOccurrence(
        recurrenceId: $recurrenceId,
        originalStartsAt: $start,
        originalEndsAt: $end,
        startsAt: $start,
        endsAt: $end,
        allDay: false,
    );
    $row = $materializer->ensureOccurrence($service, $occurrence);
    $rowId = $row->getKey();
    if (! is_int($rowId) && ! is_string($rowId)) {
        throw new RuntimeException('Materialisiertes Vorkommen ohne ID.');
    }
    fwrite(STDOUT, (string) $rowId);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage()."\n");
    exit(10);
}
