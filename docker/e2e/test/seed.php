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

use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Seating\SeatingSection;
use App\Models\Service;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;

/**
 * Ermittelt das Laravel-Wurzelverzeichnis der isolierten E2E-Testinstanz.
 *
 * Der Pfad ist über E2E_APP_ROOT überschreibbar und zeigt im Compose-Stack auf
 * den eingebundenen Anwendungsordner. Es wird bewusst keine .env-Datei gelesen.
 *
 * @return string Verzeichnis mit vendor/ und bootstrap/app.php.
 */
function e2eAppRoot(): string
{
    $root = getenv('E2E_APP_ROOT') ?: '/var/www/html';
    if (! is_file($root.'/vendor/autoload.php') || ! is_file($root.'/bootstrap/app.php')) {
        throw new RuntimeException('Laravel-Wurzelverzeichnis für E2E-Fixtures nicht gefunden: '.$root);
    }

    return $root;
}

/**
 * Legt die minimalen Fixtures in der bereits migrierten, isolierten Testdatenbank an.
 *
 * Es werden ausschließlich synthetische Daten ohne personenbezogene Werte
 * eingefügt. Die Rollen und Berechtigungen müssen zuvor über den RoleSeeder
 * angelegt worden sein. Der Rückgabewert wird als JSON an das aufrufende Skript
 * ausgegeben und dort in PLAYWRIGHT_E2E_*-Variablen übersetzt.
 *
 * @return array<string, string> Verbindungs- und Fixture-Werte für Playwright.
 */
function e2eCreateFixtures(): array
{
    $email = 'e2e-user@example.test';
    $user = User::query()->where('email', $email)->first();
    if ($user === null) {
        $user = User::factory()->create([
            'email' => $email,
            'first_name' => 'E2E',
            'last_name' => 'Testperson',
            'password' => Hash::make('e2e-isolated-test-only'),
            'email_verified_at' => now(),
            'is_official_user' => true,
            'security_onboarding_email_logins' => 0,
        ]);
    }

    $role = Role::query()->where('name', 'Gottesdienstbearbeiter:in')->first();
    if ($role === null) {
        throw new RuntimeException('Die Rollen wurden nicht initialisiert; RoleSeeder ausführen.');
    }
    if (! $user->hasRole($role)) {
        $user->assignRole($role);
    }

    $cityName = 'E2E-Testgemeinde';
    $city = City::query()->where('name', $cityName)->first();
    if ($city === null) {
        $city = City::factory()->create(['name' => $cityName]);
    }
    DB::table('city_user')->updateOrInsert(
        ['city_id' => $city->id, 'user_id' => $user->id],
        ['permission' => 'w', 'sorting' => 0, 'created_at' => now(), 'updated_at' => now()],
    );

    $locationName = 'E2E-Testkirche';
    $location = Location::query()->where('name', $locationName)->first();
    if ($location === null) {
        $location = Location::factory()->create([
            'name' => $locationName,
            'city_id' => $city->id,
        ]);
    }

    $section = SeatingSection::query()->where('location_id', $location->id)->first();
    if ($section === null) {
        $section = SeatingSection::factory()->create([
            'location_id' => $location->id,
            'title' => 'E2E-Schiff',
        ]);
    }

    if (DB::table('seating_rows')->where('seating_section_id', $section->id)->count() === 0) {
        $now = now();
        DB::table('seating_rows')->insert([
            [
                'seating_section_id' => $section->id,
                'title' => '01',
                'seats' => 10,
                'divides_into' => 1,
                'spacing' => 0,
                'split' => '1,2',
                'color' => '#ffffff',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'seating_section_id' => $section->id,
                'title' => '02',
                'seats' => 10,
                'divides_into' => 1,
                'spacing' => 0,
                'split' => '1,2',
                'color' => '#ffffff',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    $title = 'E2E-Gottesdienst';
    $service = Service::query()->where('title', $title)->first();
    if ($service === null) {
        $service = Service::factory()->create([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'title' => $title,
            'date' => now('Europe/Berlin')->addDay()->setTime(10, 0)->utc(),
            'time' => '10:00',
            'offerings_counter1' => 'E2E',
            'offerings_counter2' => 'Test',
            'offering_amount' => '',
            'offering_type' => '',
        ]);
    }

    $nextServiceTitle = 'E2E-Folgegottesdienst';
    if (! Service::query()->where('title', $nextServiceTitle)->exists()) {
        Service::factory()->create([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'title' => $nextServiceTitle,
            'date' => now('Europe/Berlin')->addDays(2)->setTime(10, 0)->utc(),
            'time' => '10:00',
            'offering_amount' => '',
            'offering_type' => '',
        ]);
    }

    // Der Slug wird beim Anlegen vor dem Setzen der ID berechnet und bei jedem
    // Update neu erzeugt. Er wird hier einmal mit bekannter ID stabilisiert,
    // damit der Fixture-Slug auch nach Opfer- und Echtzeit-Tests gültig bleibt.
    $stableSlug = $service->createSlug();
    if ($service->slug !== $stableSlug) {
        $service->slug = $stableSlug;
        $service->saveQuietly();
    }

    // Frisch pro Lauf erzeugt: eine fest codierte signierte URL darf nicht eingecheckt werden.
    $offeringsUrl = URL::signedRoute('offerings.public', ['city' => $city]);

    return [
        'userId' => (string) $user->id,
        'serviceSlug' => (string) $service->slug,
        'serviceId' => (string) $service->id,
        'offeringsUrl' => $offeringsUrl,
        'fixedSeat' => '02',
    ];
}

$root = e2eAppRoot();
require $root.'/vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

echo json_encode(e2eCreateFixtures(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), "\n";
