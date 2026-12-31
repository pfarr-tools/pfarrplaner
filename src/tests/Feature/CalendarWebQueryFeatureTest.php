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

use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\CalendarService;
use App\Services\LiturgyService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Prüft die Webkalender-Migration auf den zentralen CalendarQueryService.
 */
class CalendarWebQueryFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        foreach (range((int) date('Y') - 2, (int) date('Y') + 2) as $year) {
            Storage::put("liturgy/{$year}.json", '{"Tage":[]}');
        }
        Storage::put('liturgy/.json', '{"Tage":[]}');
        $calendars = new \ReflectionProperty(LiturgyService::class, 'calendars');
        $calendars->setAccessible(true);
        $calendars->setValue(null, []);
    }

    /**
     * Prüft, dass Gemeindeberechtigungen und -wechsel sofort wirken.
     */
    public function test_city_permissions_control_month_services_immediately(): void
    {
        $visibleCity = City::factory()->create();
        $hiddenCity = City::factory()->create();
        $user = User::factory()->create();
        $user->cities()->attach($visibleCity->id, ['permission' => 'r']);
        $visible = Service::factory()->create([
            'city_id' => $visibleCity->id,
            'date' => '2026-06-07 10:00:00',
        ]);
        $hidden = Service::factory()->create([
            'city_id' => $hiddenCity->id,
            'date' => '2026-06-07 10:00:00',
        ]);

        $payload = CalendarService::buildMonthPayload(Carbon::parse('2026-06-01'), $user);
        $ids = $this->serviceIds($payload, '2026-06-07');
        self::assertContains($visible->id, $ids);
        self::assertNotContains($hidden->id, $ids);

        $user->cities()->attach($hiddenCity->id, ['permission' => 'r']);
        $updated = CalendarService::buildMonthPayload(Carbon::parse('2026-06-01'), $user);
        self::assertContains($hidden->id, $this->serviceIds($updated, '2026-06-07'));

        $user->cities()->detach($visibleCity->id);
        $removed = CalendarService::buildMonthPayload(Carbon::parse('2026-06-01'), $user);
        self::assertNotContains($visible->id, $this->serviceIds($removed, '2026-06-07'));
    }

    /**
     * Prüft, dass private Abwesenheiten nur für Beteiligte erscheinen.
     */
    public function test_private_absences_are_only_visible_to_participants(): void
    {
        $city = City::factory()->create();
        $owner = User::factory()->create(['show_vacations_with_services' => true]);
        $foreign = User::factory()->create();
        $owner->cities()->attach($city->id, ['permission' => 'r']);
        $foreign->cities()->attach($city->id, ['permission' => 'r']);
        Service::factory()->create([
            'city_id' => $city->id,
            'date' => '2026-06-07 10:00:00',
        ]);
        Absence::factory()->create([
            'user_id' => $owner->id,
            'from' => '2026-06-07',
            'to' => '2026-06-07',
            'reason' => 'Privat',
        ]);

        $ownerPayload = CalendarService::buildMonthPayload(Carbon::parse('2026-06-01'), $owner);
        $foreignPayload = CalendarService::buildMonthPayload(Carbon::parse('2026-06-01'), $foreign);
        $ownerDay = $this->dayData($ownerPayload, '2026-06-07');
        $foreignDay = $this->dayData($foreignPayload, '2026-06-07');
        self::assertCount(1, $ownerDay['absences']);
        self::assertSame([], $foreignDay['absences']);
    }

    /**
     * Prüft Monatsgrenzen, Zeitzonen und die korrekte Zuordnung zu Tagen.
     */
    public function test_month_boundaries_include_only_services_inside_the_requested_month(): void
    {
        $city = City::factory()->create();
        $user = User::factory()->create();
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $lastOfMonth = Service::factory()->create([
            'city_id' => $city->id,
            'date' => '2026-06-30 23:30:00',
        ]);
        $firstOfNext = Service::factory()->create([
            'city_id' => $city->id,
            'date' => '2026-07-01 00:30:00',
        ]);

        $june = CalendarService::buildMonthPayload(Carbon::parse('2026-06-01'), $user);
        $july = CalendarService::buildMonthPayload(Carbon::parse('2026-07-01'), $user);
        $juneData = $june['data'] ?? null;
        $julyData = $july['data'] ?? null;
        self::assertIsArray($juneData);
        self::assertIsArray($julyData);
        self::assertSame([$lastOfMonth->id], $this->serviceIds($june, '2026-06-30'));
        self::assertArrayNotHasKey('2026-07-01', $juneData);
        self::assertSame([$firstOfNext->id], $this->serviceIds($july, '2026-07-01'));
        self::assertArrayNotHasKey('2026-06-30', $julyData);
    }

    /**
     * Prüft, dass die Zahl der Abfragen mit der Zahl der Gottesdienste nicht wächst.
     */
    public function test_month_payload_does_not_issue_n_plus_one_queries(): void
    {
        $city = City::factory()->create();
        $user = User::factory()->create();
        $user->cities()->attach($city->id, ['permission' => 'r']);
        foreach (range(1, 2) as $day) {
            Service::factory()->create([
                'city_id' => $city->id,
                'date' => sprintf('2026-06-%02d 10:00:00', $day),
            ]);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        CalendarService::buildMonthPayload(Carbon::parse('2026-06-01'), $user);
        $smallCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        foreach (range(3, 9) as $day) {
            Service::factory()->create([
                'city_id' => $city->id,
                'date' => sprintf('2026-06-%02d 10:00:00', $day),
            ]);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        CalendarService::buildMonthPayload(Carbon::parse('2026-06-01'), $user);
        $largeCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        self::assertLessThanOrEqual($smallCount + 2, $largeCount);
        self::assertLessThan(40, $largeCount);
    }

    /**
     * @param  array<string, mixed>  $payload  Monatsnutzlast.
     * @return list<int|string>
     */
    private function serviceIds(array $payload, string $date): array
    {
        $day = $this->dayData($payload, $date);
        $ids = [];
        foreach ($day['services'] as $cityServices) {
            if (! is_array($cityServices)) {
                continue;
            }
            foreach ($cityServices as $service) {
                if (is_array($service) && isset($service['id']) && (is_int($service['id']) || is_string($service['id']))) {
                    $ids[] = $service['id'];
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<string, mixed>  $payload  Monatsnutzlast.
     * @return array{absences: array<int|string, mixed>, services: array<int|string, mixed>}
     */
    private function dayData(array $payload, string $date): array
    {
        $data = $payload['data'] ?? null;
        self::assertIsArray($data);
        $day = $data[$date] ?? null;
        self::assertIsArray($day);
        $absences = $day['absences'] ?? [];
        $services = $day['services'] ?? [];
        self::assertIsArray($absences);
        self::assertIsArray($services);

        return ['absences' => $absences, 'services' => $services];
    }
}
