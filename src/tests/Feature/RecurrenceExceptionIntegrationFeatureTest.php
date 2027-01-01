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
use App\Calendar\Services\RecurrenceExceptionService;
use App\Calendar\Services\RecurrenceService;
use App\Models\Calendar\CalendarEntry;
use App\Models\Calendar\Occurence;
use App\Models\Calendar\ServiceRecurrenceException;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use Carbon\CarbonImmutable;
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

    public function test_service_persists_move_override_and_addition_exceptions(): void
    {
        $service = Service::factory()->createOne([
            'date' => '2026-06-07 07:00:00',
            'rrule' => 'FREQ=WEEKLY;COUNT=4',
        ]);
        $service->participants()->attach(User::factory()->createOne()->id, ['category' => 'P']);
        $exceptions = app(RecurrenceExceptionService::class);
        $original = CarbonImmutable::parse('2026-06-14 07:00:00', 'UTC');
        $moved = $exceptions->moveOccurrence(
            $service,
            $original,
            $original->addDay()->setTime(15, 0),
            $original->addDay()->setTime(16, 0),
            'Verschoben',
        );
        self::assertSame(ServiceRecurrenceException::KIND_MOVE, $moved->kind);

        $override = $exceptions->overrideOccurrence($service, $original->addWeek(), ['title' => 'Geändert']);
        self::assertSame(ServiceRecurrenceException::KIND_OVERRIDE, $override->kind);
        self::assertSame(['title' => 'Geändert'], $override->overrides);

        $addition = $exceptions->addOccurrence(
            $service,
            CarbonImmutable::parse('2026-06-20 10:00:00', 'UTC'),
            CarbonImmutable::parse('2026-06-20 11:00:00', 'UTC'),
            'Zusatz',
        );
        self::assertSame(ServiceRecurrenceException::KIND_ADD, $addition->kind);

        $result = app(RecurrenceService::class)->expand($service);
        self::assertTrue($result->occurrences !== []);
        self::assertNotContains(
            '20260614T070000',
            array_map(static fn (RecurrenceOccurrence $occurrence): string => $occurrence->recurrenceId, $result->occurrences),
        );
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

    /**
     * Prüft automatische Reprojektion und Materialisierung bei Anlage, Änderung und Löschung einer Serienausnahme.
     */
    public function test_exception_changes_auto_project_and_materialize_without_manual_projection(): void
    {
        $service = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
        ]);
        $original = CarbonImmutable::parse('2026-06-14 10:00:00', 'Europe/Berlin')->utc();
        $movedStart = CarbonImmutable::parse('2026-06-15 15:00:00', 'Europe/Berlin')->utc();
        $movedEnd = CarbonImmutable::parse('2026-06-15 16:00:00', 'Europe/Berlin')->utc();

        self::assertSame(3, Occurence::query()->where('service_id', $service->id)->count());
        $main = CalendarEntry::query()
            ->where('source_type', 'service')
            ->where('source_id', (string) $service->id)
            ->where('source_key', '')
            ->firstOrFail();
        self::assertSame([], $main->metadata['exdates'] ?? []);

        $exceptions = app(RecurrenceExceptionService::class);
        $cancel = $exceptions->cancelOccurrence($service, $original);
        self::assertSame(2, Occurence::query()->where('service_id', $service->id)->count());
        $main->refresh();
        self::assertSame(['20260614T100000'], $main->metadata['exdates'] ?? []);

        $moved = $exceptions->moveOccurrence($service, $original, $movedStart, $movedEnd);
        self::assertSame($cancel->id, $moved->id);
        self::assertSame(3, Occurence::query()->where('service_id', $service->id)->count());
        self::assertDatabaseHas('occurences', [
            'service_id' => $service->id,
            'start' => $movedStart->format('Y-m-d H:i:s'),
        ]);
        $main->refresh();
        $mainExdates = $main->metadata['exdates'] ?? [];
        self::assertIsArray($mainExdates);
        self::assertContains('20260614T100000', $mainExdates);
        $moveEntry = CalendarEntry::query()
            ->where('source_type', 'service')
            ->where('source_id', (string) $service->id)
            ->where('source_key', 'move-'.$moved->id)
            ->first();
        self::assertInstanceOf(CalendarEntry::class, $moveEntry);
        self::assertTrue($moveEntry->is_exception);
        self::assertSame('20260614T100000', $moveEntry->recurrence_id);
        $moveEntryId = $moveEntry->id;

        $moved->delete();
        self::assertSame(3, Occurence::query()->where('service_id', $service->id)->count());
        self::assertDatabaseHas('occurences', [
            'service_id' => $service->id,
            'start' => $original->format('Y-m-d H:i:s'),
        ]);
        self::assertNull(CalendarEntry::query()->find($moveEntryId));
        $main->refresh();
        self::assertSame([], $main->metadata['exdates'] ?? []);
    }

    /**
     * Prüft stabile Geschwister-IDs und funktionierende UI-/API-Aufrufe für verschobene Vorkommen.
     */
    public function test_web_and_api_occurrence_actions_keep_sibling_ids_stable(): void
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

            $exceptions = app(RecurrenceExceptionService::class);
            $exceptions->moveOccurrence(
                $service,
                CarbonImmutable::parse('2026-06-21 10:00:00', 'Europe/Berlin')->utc(),
                CarbonImmutable::parse('2026-06-22 15:00:00', 'Europe/Berlin')->utc(),
                CarbonImmutable::parse('2026-06-22 16:00:00', 'Europe/Berlin')->utc(),
            );
            self::assertDatabaseHas('occurences', [
                'id' => $ids['20260621T100000'],
                'service_id' => $serviceId,
                'start' => '2026-06-22 13:00:00',
            ]);
            $moved = Occurence::query()->findOrFail($ids['20260621T100000']);
            $this->actingAs($user)
                ->delete(route('occurence.destroy', $moved))
                ->assertRedirect();
            self::assertDatabaseMissing('occurences', ['id' => $ids['20260621T100000']]);
            self::assertSame(3, Occurence::query()->where('service_id', $serviceId)->count());
            foreach (['20260607T100000', '20260614T100000', '20260628T100000'] as $key) {
                self::assertDatabaseHas('occurences', ['id' => $ids[$key], 'service_id' => $serviceId]);
            }
            self::assertSame(1, ServiceRecurrenceException::query()
                ->where('service_id', $serviceId)
                ->where('original_starts_at', '2026-06-21 08:00:00')
                ->where('kind', ServiceRecurrenceException::KIND_CANCEL)
                ->count());

            $this->actingAs($user, 'api')
                ->deleteJson(route('api.occurence.destroy', ['occurence' => $ids['20260628T100000']]))
                ->assertOk();
            self::assertDatabaseMissing('occurences', ['id' => $ids['20260628T100000']]);
            self::assertDatabaseHas('occurences', ['id' => $ids['20260607T100000'], 'service_id' => $serviceId]);
            self::assertDatabaseHas('occurences', ['id' => $ids['20260614T100000'], 'service_id' => $serviceId]);

            $this->actingAs($user)
                ->get(route('occurence.edit', $ids['20260614T100000']))
                ->assertRedirect();
            self::assertDatabaseMissing('occurences', ['id' => $ids['20260614T100000']]);
            self::assertDatabaseHas('occurences', ['id' => $ids['20260607T100000'], 'service_id' => $serviceId]);
            self::assertSame(2, Service::query()->isNotAgenda()->count());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
