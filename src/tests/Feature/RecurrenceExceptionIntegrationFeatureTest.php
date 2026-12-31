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

use App\Calendar\Data\RecurrenceOccurrence;
use App\Calendar\Services\RecurrenceService;
use App\Models\Calendar\Occurence;
use App\Models\Calendar\ServiceRecurrenceException;
use App\Models\People\User;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Prüft dauerhafte Absagen über Web-/API-Controller und RecurrenceService.
 */
class RecurrenceExceptionIntegrationFeatureTest extends TestCase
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
    }

    public function test_web_destroy_stores_durable_cancel_exception(): void
    {
        $user = User::factory()->createOne();
        $service = Service::factory()->createOne([
            'date' => '2026-06-07 07:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
        ]);
        $service->participants()->attach($user->id, ['category' => 'P']);
        $occurence = Occurence::query()->where('service_id', $service->id)->orderByDesc('start')->firstOrFail();
        $startsAt = $occurence->start;
        $this->actingAs($user)
            ->delete(route('occurence.destroy', $occurence))
            ->assertRedirect();

        self::assertDatabaseMissing('occurences', ['id' => $occurence->id]);
        self::assertDatabaseHas('service_recurrence_exceptions', [
            'service_id' => $service->id,
            'kind' => ServiceRecurrenceException::KIND_CANCEL,
        ]);

        $service->update(['title' => 'Titel geändert']);
        $result = app(RecurrenceService::class)->expand($service->fresh() ?? $service);
        $recurrenceIds = array_map(
            static fn (RecurrenceOccurrence $occurrence): string => $occurrence->recurrenceId,
            $result->occurrences,
        );
        self::assertCount(2, $result->occurrences);
        self::assertNotContains($startsAt->format('Ymd\THis'), $recurrenceIds);
    }

    public function test_api_destroy_stores_durable_cancel_exception(): void
    {
        $user = User::factory()->createOne();
        $service = Service::factory()->createOne([
            'date' => '2026-06-07 07:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=2',
        ]);
        $service->participants()->attach($user->id, ['category' => 'P']);
        $occurence = Occurence::query()->where('service_id', $service->id)->orderByDesc('start')->firstOrFail();

        $this->actingAs($user, 'api')
            ->deleteJson(route('api.occurence.destroy', $occurence))
            ->assertOk();

        self::assertDatabaseHas('service_recurrence_exceptions', [
            'service_id' => $service->id,
            'kind' => ServiceRecurrenceException::KIND_CANCEL,
        ]);
        self::assertDatabaseMissing('occurences', ['id' => $occurence->id]);
    }
}
