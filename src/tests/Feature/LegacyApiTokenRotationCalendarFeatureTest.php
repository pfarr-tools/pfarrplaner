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

namespace Tests\Feature;

use App\Http\Controllers\ICalController;
use App\Http\Middleware\Support\LegacyApiTokenRotation;
use App\Models\People\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

/**
 * Prüft die Rotationssperre für CalDAV- und iCalendar-Zugangsdaten.
 *
 * Die direkten Aufrufe des Legacy-Guards in diesen Controllern müssen einen
 * abgelaufenen Legacy-Wert genauso ablehnen wie die DAV-Middleware, während
 * gültige persönliche Sanctum-Tokens weiterhin funktionieren.
 */
final class LegacyApiTokenRotationCalendarFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** CalDAV lehnt eine rotierte Legacy-Zugangsdaten nach der Gnadenfrist ab. */
    public function test_caldav_rejects_revoked_legacy_token_after_grace_period(): void
    {
        config(['auth.api_token_rotation.enabled' => true, 'auth.api_token_rotation.grace_minutes' => 0]);
        $token = 'dav-legacy-token-rotation-272';
        $user = $this->calendarUser(['api_token' => $token]);
        self::assertIsString(LegacyApiTokenRotation::rotate($user));

        $this->davOptions((string) $user->email, $token)->assertUnauthorized();
        self::assertGuest();
    }

    /** CalDAV akzeptiert die Legacy-Zugangsdaten innerhalb der Gnadenfrist weiterhin. */
    public function test_caldav_accepts_legacy_token_during_grace_period(): void
    {
        config(['auth.api_token_rotation.enabled' => true, 'auth.api_token_rotation.grace_minutes' => 60]);
        $token = 'dav-legacy-token-innerhalb-der-frist-272';
        $user = $this->calendarUser(['api_token' => $token]);
        self::assertIsString(LegacyApiTokenRotation::rotate($user));

        $this->davOptions((string) $user->email, $token)->assertOk();
        self::assertAuthenticatedAs($user);
    }

    /** CalDAV bleibt für Sanctum-Tokens erreichbar, auch wenn ein Legacy-Wert widerrufen ist. */
    public function test_caldav_keeps_accepting_sanctum_token_after_legacy_revocation(): void
    {
        config(['auth.api_token_rotation.enabled' => true, 'auth.api_token_rotation.grace_minutes' => 0]);
        $user = $this->calendarUser(['api_token' => 'dav-alt-legacy-token-272']);
        self::assertIsString(LegacyApiTokenRotation::rotate($user));
        $sanctumToken = $user->createToken('CalDAV-Rotation-272')->plainTextToken;

        $this->davOptions((string) $user->email, $sanctumToken)->assertOk();
        self::assertAuthenticatedAs($user);
    }

    /** Die iCalendar-Tokenprüfung lehnt eine rotierte Legacy-Zugangsdaten ab. */
    public function test_ical_check_token_rejects_revoked_legacy_token(): void
    {
        config(['auth.api_token_rotation.enabled' => true, 'auth.api_token_rotation.grace_minutes' => 0]);
        $token = 'ical-legacy-token-rotation-272';
        $user = User::factory()->create(['api_token' => $token]);
        self::assertIsString(LegacyApiTokenRotation::rotate($user));
        $controller = new ICalController;
        $method = new ReflectionMethod($controller, 'checkToken');

        try {
            $method->invoke($controller, $token);
            self::fail('Eine widerrufene Legacy-Zugangsdaten darf keinen iCalendar-Zugriff erlauben.');
        } catch (HttpExceptionInterface $exception) {
            self::assertSame(401, $exception->getStatusCode());
        }
    }

    /** Der iCalendar-Export verweigert eine rotierte Legacy-Zugangsdaten mit HTTP 403. */
    public function test_ical_export_rejects_revoked_legacy_token(): void
    {
        config(['auth.api_token_rotation.enabled' => true, 'auth.api_token_rotation.grace_minutes' => 0]);
        $token = 'ical-export-legacy-token-rotation-272';
        $user = User::factory()->create(['api_token' => $token]);
        self::assertIsString(LegacyApiTokenRotation::rotate($user));

        $this->get(route('ical.export', [$user, $token, 'absences']))->assertForbidden();
    }

    /** Die iCalendar-Tokenprüfung akzeptiert Sanctum-Tokens trotz widerrufenen Legacy-Werts. */
    public function test_ical_check_token_accepts_sanctum_token_after_legacy_revocation(): void
    {
        config(['auth.api_token_rotation.enabled' => true, 'auth.api_token_rotation.grace_minutes' => 0]);
        $user = User::factory()->create(['api_token' => 'ical-alt-legacy-token-272']);
        self::assertIsString(LegacyApiTokenRotation::rotate($user));
        $sanctumToken = $user->createToken('Kalender-Rotation-272')->plainTextToken;
        $controller = new ICalController;
        $method = new ReflectionMethod($controller, 'checkToken');

        $method->invoke($controller, $sanctumToken);

        $property = new ReflectionProperty(ICalController::class, 'user');
        $authenticatedUser = $property->getValue($controller);
        self::assertInstanceOf(User::class, $authenticatedUser);
        self::assertSame($user->getKey(), $authenticatedUser->getKey());
    }

    /**
     * Sendet eine optionale DAV-Anfrage mit Basic-Zugangsdaten.
     *
     * @return TestResponse<Response> Antwort.
     */
    private function davOptions(string $email, string $password): TestResponse
    {
        return $this->withServerVariables([
            'PHP_AUTH_USER' => $email,
            'PHP_AUTH_PW' => $password,
        ])->call('OPTIONS', '/dav/');
    }

    /**
     * Erzeugt einen kalenderberechtigten Nutzer für die CalDAV-Prüfung.
     *
     * @param  array<string, mixed>  $attributes  Zusätzliche Nutzerattribute.
     * @return User Angelegter Benutzer mit Kalenderverbindung.
     */
    private function calendarUser(array $attributes): User
    {
        $user = User::factory()->create(array_merge([
            'email' => 'calendar-rotation-272@example.test',
            'is_official_user' => true,
        ], $attributes));
        DB::table('calendar_connections')->insert([
            'user_id' => $user->getKey(),
            'title' => 'Kalender',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }
}
