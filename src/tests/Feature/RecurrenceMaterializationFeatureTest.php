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

use App\Calendar\Services\RecurrenceExceptionService;
use App\Models\Calendar\CalendarHolidayCoverage;
use App\Models\Calendar\Occurence;
use App\Models\Calendar\SchoolHolidayPeriod;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Prüft die materialisierte Serienprojektion inklusive Ausnahmen und Horizont.
 */
class RecurrenceMaterializationFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        foreach (range((int) date('Y') - 2, (int) date('Y') + 3) as $year) {
            Storage::put("liturgy/{$year}.json", '{"Tage":[]}');
        }
        Storage::put('liturgy/.json', '{"Tage":[]}');
    }

    public function test_observer_materializes_series_with_holiday_exclusion_and_durable_cancel(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-01 12:00:00', 'Europe/Berlin'));
        CalendarHolidayCoverage::query()->create([
            'state' => 'BW', 'year' => 2026, 'kind' => 'school', 'source' => 'test',
        ]);
        SchoolHolidayPeriod::query()->create([
            'state' => 'BW', 'name' => 'Ferien', 'starts_on' => '2026-06-13', 'ends_on' => '2026-06-15',
            'source' => 'test',
        ]);
        $service = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-06-07 07:00:00', 'UTC'),
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
            'exclude_school_holidays' => true,
            'school_holiday_state' => 'BW',
        ]);
        CarbonImmutable::setTestNow();
        self::assertSame(2, Occurence::query()->where('service_id', $service->id)->count());

        app(RecurrenceExceptionService::class)->cancelOccurrence(
            $service,
            CarbonImmutable::parse('2026-06-21 07:00:00', 'UTC'),
        );
        $service->update(['title' => 'Geänderter Titel']);

        self::assertSame(1, Occurence::query()->where('service_id', $service->id)->count());
        self::assertDatabaseHas('occurences', [
            'service_id' => $service->id,
            'start' => '2026-06-07 07:00:00',
        ]);
    }

    public function test_refresh_command_is_idempotent_and_keeps_single_occurrences(): void
    {
        $series = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-06-07 07:00:00', 'UTC'),
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
        ]);
        $single = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2020-01-01 10:00:00', 'UTC'),
            'rrule' => '',
        ]);
        Occurence::query()->where('service_id', $series->id)->delete();

        self::assertSame(0, Artisan::call('calendar:recurrence:refresh'));
        self::assertStringContainsString('1 wiederkehrende Gottesdienste aktualisiert.', Artisan::output());

        self::assertSame(3, Occurence::query()->where('service_id', $series->id)->count());
        self::assertSame(1, Occurence::query()->where('service_id', $single->id)->count());
    }
}
