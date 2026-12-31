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

use App\Models\People\User;
use App\Models\Service;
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
}
