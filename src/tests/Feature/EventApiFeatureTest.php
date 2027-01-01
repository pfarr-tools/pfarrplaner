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

use App\Models\Calendar\Occurence;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventApiFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-01 12:00:00', 'Europe/Berlin'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /**
     * @return void
     */
    public function test_by_range_returns404_for_malformed_calendar_key()
    {
        $user = User::factory()->create();

        // Calendar keys must have the format 'type:id'; plain strings abort with 404.
        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.events.range', [
                'calendar' => 'unknown',
                'start' => '2024-01-01',
                'end' => '2024-01-31',
            ]));

        $response->assertNotFound();
    }

    /**
     * @return void
     */
    public function test_by_range_requires_auth()
    {
        $response = $this->getJson(route('api.events.range', [
            'calendar' => 'unknown',
            'start' => '2024-01-01',
            'end' => '2024-01-31',
        ]));

        $response->assertUnauthorized();
    }

    /**
     * Liefert für Serienvorkommen die materialisierten Vorkommens-IDs.
     */
    public function test_by_range_returns_materialized_occurrence_ids_for_series(): void
    {
        $city = City::factory()->createOne();
        $user = User::factory()->createOne();
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $service = Service::factory()->createOne([
            'city_id' => $city->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
            'hidden' => false,
            'event_class' => 'service',
        ]);

        $materializedIds = Occurence::query()
            ->where('service_id', $service->id)
            ->orderBy('start')
            ->pluck('id')
            ->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)
            ->all();
        self::assertCount(3, $materializedIds);

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.events.range', [
                'calendar' => 'city:'.$city->id,
                'start' => '2026-06-01',
                'end' => '2026-06-30',
            ]));
        $response->assertOk();
        $response->assertJsonCount(3, 'data');
        $rows = $response->json('data');
        self::assertIsArray($rows);
        $returnedIds = [];
        foreach ($rows as $row) {
            self::assertIsArray($row);
            $raw = $row['raw'] ?? null;
            self::assertIsArray($raw);
            $occurenceId = $raw['occurence_id'] ?? null;
            self::assertTrue(is_numeric($occurenceId));
            $returnedIds[] = (int) $occurenceId;
        }
        sort($returnedIds);
        self::assertSame($materializedIds, $returnedIds);
    }

    /**
     * Liefert auch außerhalb des Materialisierungshorizonts dauerhaft stabile Vorkommens-IDs.
     */
    public function test_by_range_materializes_stable_occurrence_ids_outside_regular_horizon(): void
    {
        $city = City::factory()->createOne();
        $user = User::factory()->createOne();
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $service = Service::factory()->createOne([
            'city_id' => $city->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;UNTIL=20321231T225959Z',
            'hidden' => false,
            'event_class' => 'service',
        ]);
        self::assertSame(
            0,
            Occurence::query()
                ->where('service_id', $service->id)
                ->where('start', '>=', '2032-01-01 00:00:00')
                ->count(),
        );
        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.events.range', [
                'calendar' => 'city:'.$city->id,
                'start' => '2032-01-01',
                'end' => '2032-01-31',
            ]));
        $response->assertOk();
        $response->assertJsonCount(4, 'data');
        $rows = $response->json('data');
        self::assertIsArray($rows);
        $firstIds = [];
        foreach ($rows as $row) {
            self::assertIsArray($row);
            $raw = $row['raw'] ?? null;
            self::assertIsArray($raw);
            $occurenceId = $raw['occurence_id'] ?? null;
            self::assertTrue(is_numeric($occurenceId));
            $firstIds[] = (int) $occurenceId;
        }
        $second = $this->actingAs($user, 'api')
            ->getJson(route('api.events.range', [
                'calendar' => 'city:'.$city->id,
                'start' => '2032-01-01',
                'end' => '2032-01-31',
            ]));
        $second->assertOk();
        $secondRows = $second->json('data');
        self::assertIsArray($secondRows);
        $secondIds = [];
        foreach ($secondRows as $row) {
            self::assertIsArray($row);
            $raw = $row['raw'] ?? null;
            self::assertIsArray($raw);
            $value = $raw['occurence_id'] ?? null;
            self::assertTrue(is_numeric($value));
            $secondIds[] = (int) $value;
        }
        self::assertSame($firstIds, $secondIds);
        self::assertSame(4, Occurence::query()
            ->where('service_id', $service->id)
            ->where('start', '>=', '2032-01-01 00:00:00')
            ->whereNotNull('recurrence_key')
            ->count());
    }
}
