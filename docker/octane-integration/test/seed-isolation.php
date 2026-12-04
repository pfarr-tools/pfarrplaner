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

use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;

require '/var/www/html/vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/*
 * Die Daten werden ausschließlich in der isolierten Testdatenbank des
 * Compose-Projekts angelegt. Es wird keine .env-Datei gelesen oder überschrieben.
 */
$cityAName = (string) (getenv('OCTANE_CITY_A_NAME') ?: 'Octane-Gemeinde-A');
$cityBName = (string) (getenv('OCTANE_CITY_B_NAME') ?: 'Octane-Gemeinde-B');
$output = (string) (getenv('OCTANE_SEED_OUTPUT') ?: '/results/octane-seed.json');

$cityA = City::firstOrCreate(['name' => $cityAName]);
$cityB = City::firstOrCreate(['name' => $cityBName]);

/**
 * Legt einen benutzerfreundlichen, aber nicht privilegierten Testbenutzer an.
 *
 * @param  string  $email  Eindeutige Testadresse.
 * @param  string  $lastName  Nachname für die Nachverfolgbarkeit in Antworten.
 * @return User Angelegter oder bereits vorhandener Benutzer.
 */
$createUser = static function (string $email, string $lastName): User {
    return User::firstOrCreate(
        ['email' => $email],
        [
            'first_name' => 'Integration',
            'last_name' => $lastName,
            'password' => Hash::make('octane-integration-password'),
            'is_official_user' => true,
        ]
    );
};

$userA = $createUser('octane-integration-a@example.invalid', 'A');
$userB = $createUser('octane-integration-b@example.invalid', 'B');

$userA->cities()->sync([$cityA->id => ['permission' => 'r']]);
$userB->cities()->sync([$cityB->id => ['permission' => 'r']]);

$userA->tokens()->delete();
$userB->tokens()->delete();
$tokenA = $userA->createToken('octane-integration')->plainTextToken;
$tokenB = $userB->createToken('octane-integration')->plainTextToken;

$payload = [
    'token_a' => $tokenA,
    'token_b' => $tokenB,
    'city_a' => $cityAName,
    'city_b' => $cityBName,
    'database' => (string) config('database.connections.mysql.database'),
];

if (file_put_contents($output, json_encode($payload, JSON_THROW_ON_ERROR)."\n", LOCK_EX) === false) {
    fwrite(STDERR, "Seed-Ergebnis konnte nicht geschrieben werden: {$output}\n");
    exit(1);
}

echo "Octane-Integrationstest-Daten angelegt in {$payload['database']}\n";
