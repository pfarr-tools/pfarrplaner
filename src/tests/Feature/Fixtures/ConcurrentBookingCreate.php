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

use App\Contracts\Booking\CreatesBookings;
use App\Models\People\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

$applicationRoot = dirname(__DIR__, 3);
require $applicationRoot.'/vendor/autoload.php';
/** @var Application $application Laravel application instance. */
$application = require $applicationRoot.'/bootstrap/app.php';
/** @var Kernel $kernel Console kernel used to bootstrap the test application. */
$kernel = $application->make(Kernel::class);
$kernel->bootstrap();

$serviceId = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT);
$userId = filter_var($argv[2] ?? null, FILTER_VALIDATE_INT);
$readyPath = $argv[3] ?? null;
$startPath = $argv[4] ?? null;
if (! is_int($serviceId) || ! is_int($userId) || ! is_string($readyPath) || ! is_string($startPath)) {
    fwrite(STDERR, "Invalid concurrent booking arguments.\n");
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
    fwrite(STDERR, "The concurrent booking start barrier timed out.\n");
    exit(4);
}

try {
    /** @var User $user Person, für die angemeldet wird. */
    $user = User::query()->findOrFail($userId);
    /** @var CreatesBookings $creator Anmeldung inklusive Sitzplatzsperre. */
    $creator = app(CreatesBookings::class);
    $creator->create($user, [
        'service_id' => $serviceId,
        'name' => 'Mustermann',
        'first_name' => 'Max',
        'contact' => 'max@example.com',
        'number' => 1,
        'fixed_seat' => '',
        'override_seats' => '',
        'override_split' => '',
        'email' => 'max@example.com',
    ]);
} catch (ValidationException) {
    // Der Platz wurde inzwischen vergeben oder die Kapazität ist aufgebraucht.
    exit(10);
}
