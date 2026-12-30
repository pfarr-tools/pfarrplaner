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

use App\Models\Calendar\Day;
use App\Models\Calendar\External\CalendarConnection;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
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

/**
 * Legt eine Kalenderverbindung samt einem sichtbaren Gottesdienst an.
 *
 * @param  User  $user  Kalenderberechtigter Testbenutzer.
 * @param  City  $city  Gemeinde des Testtermins.
 * @param  string  $title  Titel der Kalenderverbindung.
 * @param  string  $serviceTitle  Titel des zu synchronisierenden Gottesdiensts.
 * @return array{connection: CalendarConnection, item_uri: string} Verbindung und DAV-Objekt-URI.
 */
$createCalendar = static function (User $user, City $city, string $title, string $serviceTitle): array {
    $connection = CalendarConnection::firstOrCreate(
        ['user_id' => $user->id, 'title' => $title],
        [
            'include_hidden' => true,
            'include_alternate' => false,
            'include_vacations' => false,
            'include_rite_anniversaries' => false,
        ]
    );
    $connection->cities()->sync([$city->id => ['connection_type' => CalendarConnection::CONNECTION_TYPE_ALL]]);

    $serviceDate = now()->addDay()->setTime(10, 0);
    $service = Service::query()->where('title', $serviceTitle)->where('city_id', $city->id)->first();
    if (! $service instanceof Service) {
        $day = Day::query()->whereDate('date', $serviceDate->toDateString())->first();
        if (! $day instanceof Day) {
            $day = new Day;
            $day->forceFill([
                'date' => $serviceDate->copy()->startOfDay(),
                'name' => 'Octane-Tag '.$city->name,
                'description' => 'Octane-Integrationstest',
            ]);
            $day->save();
        }
        $location = Location::firstOrCreate(
            ['city_id' => $city->id, 'name' => 'Octane-Ort '.$city->name],
            ['default_time' => '10:00']
        );

        $service = new Service;
        $service->forceFill([
            'day_id' => $day->id,
            'location_id' => $location->id,
            'time' => '10:00',
            'description' => 'Octane-Integrationstest',
            'city_id' => $city->id,
            'date' => $serviceDate,
            'title' => $serviceTitle,
            'hidden' => false,
            'event_class' => 'service',
            'need_predicant' => false,
            'baptism' => false,
            'eucharist' => false,
            'offerings_counter1' => '',
            'offerings_counter2' => '',
            'offering_goal' => '',
            'offering_description' => '',
            'offering_type' => 'eO',
            'cc' => false,
            'cc_alt_time' => null,
            'cc_location' => '',
            'cc_lesson' => '',
            'cc_staff' => '',
            'internal_remarks' => '',
            'offering_amount' => 0,
            'meeting_url' => '',
        ]);
        $service->save();
    }

    $items = $connection->fresh()->getCalendarItems();
    if ($items === []) {
        fwrite(STDERR, "Kein Kalendereintrag für {$title} erzeugt.\n");
        exit(1);
    }

    return [
        'connection' => $connection->fresh(),
        'item_uri' => (string) $items[0]->toCalendarObject()['uri'],
    ];
};

$calendarA = $createCalendar($userA, $cityA, 'Octane-Kalender-A', 'Octane-Gottesdienst-A');
$calendarB = $createCalendar($userB, $cityB, 'Octane-Kalender-B', 'Octane-Gottesdienst-B');

$userA->tokens()->delete();
$userB->tokens()->delete();
$tokenA = $userA->createToken('octane-integration')->plainTextToken;
$tokenB = $userB->createToken('octane-integration')->plainTextToken;

$calendarPathA = (string) parse_url($calendarA['connection']->uri, PHP_URL_PATH);
$calendarPathB = (string) parse_url($calendarB['connection']->uri, PHP_URL_PATH);

$payload = [
    'token_a' => $tokenA,
    'token_b' => $tokenB,
    'email_a' => $userA->email,
    'email_b' => $userB->email,
    'city_a' => $cityAName,
    'city_b' => $cityBName,
    'calendar_path_a' => $calendarPathA,
    'calendar_path_b' => $calendarPathB,
    'calendar_item_path_a' => $calendarPathA.$calendarA['item_uri'],
    'calendar_item_path_b' => $calendarPathB.$calendarB['item_uri'],
    'calendar_item_uri_a' => $calendarA['item_uri'],
    'calendar_item_uri_b' => $calendarB['item_uri'],
    'database' => (string) config('database.connections.mysql.database'),
];

if (file_put_contents($output, json_encode($payload, JSON_THROW_ON_ERROR)."\n", LOCK_EX) === false) {
    fwrite(STDERR, "Seed-Ergebnis konnte nicht geschrieben werden: {$output}\n");
    exit(1);
}

echo "Octane-Integrationstest-Daten angelegt in {$payload['database']}\n";
