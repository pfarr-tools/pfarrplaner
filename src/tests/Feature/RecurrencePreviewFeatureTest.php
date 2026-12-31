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
 * Prüft die API-Vorschau für Terminserien und Abdeckungswarnungen.
 */
class RecurrencePreviewFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        foreach (range((int) date('Y') - 2, (int) date('Y') + 2) as $year) {
            Storage::put("liturgy/{$year}.json", '{}');
        }
        Storage::put('liturgy/.json', '{}');
    }

    public function test_preview_returns_occurrences_and_missing_coverage_warning(): void
    {
        $user = User::factory()->createOne();
        $service = Service::factory()->createOne([
            'date' => '2030-03-03 09:00:00',
        ]);
        $service->participants()->attach($user->id, ['category' => 'P']);

        $response = $this->actingAs($user, 'api')->postJson(
            route('api.service.recurrence.preview', $service),
            [
                'rrule' => 'FREQ=WEEKLY;COUNT=2',
                'exclude_school_holidays' => true,
                'school_holiday_state' => 'BW',
                'date' => '2030-03-03 09:00:00',
            ],
        );

        $response->assertOk()
            ->assertJsonPath('service_id', $service->id)
            ->assertJsonPath('coverage_complete', false)
            ->assertJsonCount(2, 'occurrences');
        $warnings = $response->json('warnings');
        self::assertIsArray($warnings);
        self::assertNotEmpty($warnings);
    }

    public function test_preview_requires_authentication_and_update_permission(): void
    {
        $service = Service::factory()->createOne();
        $this->postJson(route('api.service.recurrence.preview', $service), [])->assertUnauthorized();

        $foreign = User::factory()->createOne();
        $this->actingAs($foreign, 'api')
            ->postJson(route('api.service.recurrence.preview', $service), [])
            ->assertForbidden();
    }
}
