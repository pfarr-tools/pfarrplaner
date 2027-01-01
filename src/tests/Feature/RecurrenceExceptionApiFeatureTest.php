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
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Prüft die API für dauerhafte Serienausnahmen.
 */
class RecurrenceExceptionApiFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        foreach (range((int) date('Y') - 1, (int) date('Y') + 2) as $year) {
            Storage::put("liturgy/{$year}.json", '{}');
        }
        Storage::put('liturgy/.json', '{}');
    }

    public function test_owner_can_manage_cancel_move_override_and_add_exceptions(): void
    {
        $user = User::factory()->createOne();
        $service = Service::factory()->createOne([
            'date' => '2026-06-07 07:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=4',
        ]);
        $service->participants()->attach($user->id, ['category' => 'P']);

        $cancel = $this->actingAs($user, 'api')->postJson(
            route('api.service.recurrence-exceptions.store', $service),
            [
                'kind' => 'cancel',
                'original_starts_at' => '2026-06-14T07:00:00Z',
                'note' => 'Fällt aus',
            ],
        );
        $cancel->assertCreated()->assertJsonPath('data.kind', 'cancel');
        $cancelId = $cancel->json('data.id');
        self::assertIsInt($cancelId);

        $this->actingAs($user, 'api')->postJson(
            route('api.service.recurrence-exceptions.store', $service),
            [
                'kind' => 'move',
                'original_starts_at' => '2026-06-21T07:00:00Z',
                'starts_at' => '2026-06-22T15:00:00Z',
                'ends_at' => '2026-06-22T16:00:00Z',
            ],
        )->assertCreated()->assertJsonPath('data.kind', 'move');

        $this->actingAs($user, 'api')->postJson(
            route('api.service.recurrence-exceptions.store', $service),
            [
                'kind' => 'override',
                'original_starts_at' => '2026-06-28T07:00:00Z',
                'overrides' => ['title' => 'Geändert'],
            ],
        )->assertCreated()->assertJsonPath('data.overrides.title', 'Geändert');

        $this->actingAs($user, 'api')->postJson(
            route('api.service.recurrence-exceptions.store', $service),
            [
                'kind' => 'add',
                'starts_at' => '2026-07-04T10:00:00Z',
                'ends_at' => '2026-07-04T11:00:00Z',
                'note' => 'Zusatz',
            ],
        )->assertCreated()->assertJsonPath('data.kind', 'add');

        $this->actingAs($user, 'api')
            ->getJson(route('api.service.recurrence-exceptions.index', $service))
            ->assertOk()
            ->assertJsonCount(4, 'data');

        $this->actingAs($user, 'api')
            ->deleteJson(route('api.service.recurrence-exceptions.destroy', [$service, $cancelId]))
            ->assertNoContent();
        $this->actingAs($user, 'api')
            ->getJson(route('api.service.recurrence-exceptions.index', $service))
            ->assertJsonCount(3, 'data');
    }

    public function test_api_requires_update_permission(): void
    {
        $service = Service::factory()->createOne(['rrule' => 'FREQ=WEEKLY;COUNT=2']);
        $foreign = User::factory()->createOne();
        $this->actingAs($foreign, 'api')
            ->getJson(route('api.service.recurrence-exceptions.index', $service))
            ->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->postJson(route('api.service.recurrence-exceptions.store', $service), ['kind' => 'cancel'])
            ->assertUnauthorized();
    }

    /**
     * Prüft stabile Geschwister-IDs bei Ausnahme-CRUD und Folgeaufrufen über die API.
     */
    public function test_api_exception_crud_keeps_sibling_occurrence_ids_stable(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-01 12:00:00', 'Europe/Berlin'));
        try {
            $city = City::factory()->createOne();
            $user = User::factory()->createOne();
            $user->cities()->attach($city->id, ['permission' => 'r']);
            $service = Service::factory()->createOne([
                'city_id' => $city->id,
                'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
                'rrule' => 'FREQ=WEEKLY;COUNT=4',
            ]);
            $service->participants()->attach($user->id, ['category' => 'P']);
            $serviceId = $service->getKey();
            $ids = [];
            foreach (Occurence::query()->where('service_id', $serviceId)->get() as $row) {
                $key = $row->getAttribute('recurrence_key');
                $rowId = $row->getKey();
                self::assertIsString($key);
                self::assertIsInt($rowId);
                $ids[$key] = $rowId;
            }
            self::assertCount(4, $ids);

            $cancel = $this->actingAs($user, 'api')->postJson(
                route('api.service.recurrence-exceptions.store', $service),
                ['kind' => 'cancel', 'original_starts_at' => '2026-06-14T08:00:00Z'],
            );
            $cancel->assertCreated();
            $cancelId = $cancel->json('data.id');
            self::assertIsInt($cancelId);
            self::assertDatabaseMissing('occurences', ['id' => $ids['20260614T100000']]);
            foreach (['20260607T100000', '20260621T100000', '20260628T100000'] as $key) {
                self::assertDatabaseHas('occurences', ['id' => $ids[$key], 'service_id' => $serviceId]);
            }

            $move = $this->actingAs($user, 'api')->postJson(
                route('api.service.recurrence-exceptions.store', $service),
                [
                    'kind' => 'move',
                    'original_starts_at' => '2026-06-21T08:00:00Z',
                    'starts_at' => '2026-06-22T13:00:00Z',
                    'ends_at' => '2026-06-22T14:00:00Z',
                ],
            );
            $move->assertCreated();
            $moveId = $move->json('data.id');
            self::assertIsInt($moveId);
            self::assertDatabaseHas('occurences', [
                'id' => $ids['20260621T100000'],
                'service_id' => $serviceId,
                'start' => '2026-06-22 13:00:00',
            ]);
            self::assertDatabaseHas('occurences', ['id' => $ids['20260607T100000'], 'service_id' => $serviceId]);
            self::assertDatabaseHas('occurences', ['id' => $ids['20260628T100000'], 'service_id' => $serviceId]);

            $range = $this->actingAs($user, 'api')->getJson(route('api.events.range', [
                'calendar' => 'city:'.$city->id,
                'start' => '2026-06-01',
                'end' => '2026-07-01',
            ]));
            $range->assertOk();
            $rows = $range->json('data');
            self::assertIsArray($rows);
            $rangeIds = [];
            foreach ($rows as $row) {
                self::assertIsArray($row);
                $raw = $row['raw'] ?? null;
                self::assertIsArray($raw);
                self::assertTrue(is_numeric($raw['occurence_id'] ?? null));
                $rangeIds[] = (int) $raw['occurence_id'];
            }
            sort($rangeIds);
            self::assertSame([$ids['20260607T100000'], $ids['20260621T100000'], $ids['20260628T100000']], $rangeIds);

            $this->actingAs($user, 'api')
                ->deleteJson(route('api.occurence.destroy', ['occurence' => $ids['20260628T100000']]))
                ->assertOk();
            self::assertDatabaseMissing('occurences', ['id' => $ids['20260628T100000']]);
            self::assertDatabaseHas('occurences', ['id' => $ids['20260607T100000'], 'service_id' => $serviceId]);
            self::assertDatabaseHas('occurences', ['id' => $ids['20260621T100000'], 'service_id' => $serviceId]);

            $this->actingAs($user, 'api')
                ->deleteJson(route('api.service.recurrence-exceptions.destroy', [$service, $moveId]))
                ->assertNoContent();
            self::assertDatabaseHas('occurences', [
                'id' => $ids['20260621T100000'],
                'service_id' => $serviceId,
                'start' => '2026-06-21 08:00:00',
            ]);
            self::assertDatabaseHas('occurences', ['id' => $ids['20260607T100000'], 'service_id' => $serviceId]);

            $this->actingAs($user, 'api')
                ->deleteJson(route('api.service.recurrence-exceptions.destroy', [$service, $cancelId]))
                ->assertNoContent();
            self::assertSame(3, Occurence::query()->where('service_id', $serviceId)->count());
            self::assertDatabaseHas('occurences', ['id' => $ids['20260607T100000'], 'service_id' => $serviceId]);
            self::assertDatabaseHas('occurences', ['id' => $ids['20260621T100000'], 'service_id' => $serviceId]);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
