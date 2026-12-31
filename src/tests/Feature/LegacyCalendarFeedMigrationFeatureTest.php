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

use App\Calendar\Services\CalendarProjectionService;
use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft die tokenbasierten Legacy-iCalendar-Routen auf der zentralen Kalenderschicht.
 */
class LegacyCalendarFeedMigrationFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_uses_authorized_entries_with_legacy_uids_and_conditional_get(): void
    {
        $city = City::factory()->create();
        $user = User::factory()->create();
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $token = $user->createToken('Kalender-Feed', ['calendar:feed'])->plainTextToken;
        $visible = Service::factory()->create([
            'city_id' => $city->id,
            'date' => '2026-06-07 10:00:00',
            'hidden' => false,
        ]);
        $hidden = Service::factory()->create([
            'city_id' => $city->id,
            'date' => '2026-06-07 11:00:00',
            'hidden' => true,
        ]);
        $route = [
            'user' => $user->id,
            'token' => $token,
            'key' => 'allServices',
            'cities' => (string) $city->id,
        ];

        $response = $this->get(route('ical.export', $route));
        $response->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
        $content = (string) $response->getContent();
        self::assertStringContainsString('BEGIN:VCALENDAR', $content);
        self::assertStringContainsString('UID:'.$visible->id.'@', $content);
        self::assertStringNotContainsString('UID:'.$hidden->id.'@', $content);
        $etag = (string) $response->headers->get('ETag');
        self::assertNotSame('', $etag);

        $this->withHeaders(['If-None-Match' => $etag])
            ->get(route('ical.export', $route))
            ->assertStatus(304);

        $withHidden = $this->get(route('ical.export', array_merge($route, ['includeHidden' => 1])));
        $withHidden->assertOk();
        self::assertStringContainsString('UID:'.$hidden->id.'@', (string) $withHidden->getContent());
    }

    public function test_service_ical_route_serves_central_serialization_with_etag(): void
    {
        $city = City::factory()->create();
        $user = User::factory()->create();
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $service = Service::factory()->create([
            'city_id' => $city->id,
            'date' => '2026-06-07 10:00:00',
        ]);

        $response = $this->actingAs($user)->get(route('service.ical', $service->slug));
        $response->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
        $content = (string) $response->getContent();
        self::assertStringContainsString('BEGIN:VCALENDAR', $content);
        self::assertStringContainsString('UID:'.$service->id.'@', $content);
        $etag = (string) $response->headers->get('ETag');
        self::assertNotSame('', $etag);
        $this->withHeaders(['If-None-Match' => $etag])
            ->actingAs($user)
            ->get(route('service.ical', $service->slug))
            ->assertStatus(304);
    }

    public function test_private_and_absence_routes_use_central_entries_and_token_owner(): void
    {
        $city = City::factory()->create();
        $user = User::factory()->create(['last_name' => 'Feedtester']);
        $foreign = User::factory()->create();
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $token = $user->createToken('Kalender-Feed', ['calendar:feed'])->plainTextToken;
        $service = Service::factory()->create([
            'city_id' => $city->id,
            'date' => '2026-06-07 10:00:00',
        ]);
        $service->participants()->attach($user->id, ['category' => 'P']);
        app(CalendarProjectionService::class)->projectSource('service', (string) $service->id);
        $absence = Absence::factory()->create([
            'user_id' => $user->id,
            'from' => '2026-07-01',
            'to' => '2026-07-03',
            'reason' => 'Urlaub',
        ]);

        $private = $this->get(route('ical.private', ['name' => 'Feedtester', 'token' => $token]));
        $private->assertOk();
        self::assertStringContainsString('UID:'.$service->id.'@', (string) $private->getContent());

        $absences = $this->get(route('ical.absences', ['user' => $user->id, 'token' => $token]));
        $absences->assertOk();
        $absenceContent = (string) $absences->getContent();
        self::assertStringContainsString('BEGIN:VEVENT', $absenceContent);
        self::assertStringContainsString('UID:'.$absence->id.'@absences.', $absenceContent);

        $this->get(route('ical.absences', ['user' => $foreign->id, 'token' => $token]))
            ->assertForbidden();
    }
}
