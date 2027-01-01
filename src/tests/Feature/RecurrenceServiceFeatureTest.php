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
use App\Models\Calendar\CalendarHolidayCoverage;
use App\Models\Calendar\PublicHoliday;
use App\Models\Calendar\SchoolHolidayPeriod;
use App\Models\Calendar\ServiceRecurrenceException;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Prüft Serienexpansion, dauerhafte Ausnahmen, Ferienregeln und DST.
 */
class RecurrenceServiceFeatureTest extends TestCase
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
        config(['calendar.vacation_state' => 'BW']);
    }

    public function test_weekly_series_excludes_school_holidays_and_respects_explicit_exceptions(): void
    {
        $service = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-01-04 10:00:00', 'Europe/Berlin')->utc(),
            'end' => CarbonImmutable::parse('2026-01-04 11:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;COUNT=4',
            'exclude_school_holidays' => true,
            'school_holiday_state' => 'BW',
        ]);
        CalendarHolidayCoverage::query()->create(['state' => 'BW', 'year' => 2026, 'kind' => 'school', 'source' => 'test']);
        SchoolHolidayPeriod::query()->create([
            'state' => 'BW',
            'name' => 'Winterferien',
            'starts_on' => '2026-01-10',
            'ends_on' => '2026-01-12',
            'source' => 'test',
        ]);
        ServiceRecurrenceException::query()->create([
            'service_id' => $service->id,
            'original_starts_at' => CarbonImmutable::parse('2026-01-11 10:00:00', 'Europe/Berlin')->utc(),
            'kind' => ServiceRecurrenceException::KIND_ADD,
            'starts_at' => CarbonImmutable::parse('2026-01-13 15:00:00', 'Europe/Berlin')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-01-13 16:00:00', 'Europe/Berlin')->utc(),
            'note' => 'Zusatztermin in den Ferien',
        ]);
        ServiceRecurrenceException::query()->create([
            'service_id' => $service->id,
            'original_starts_at' => CarbonImmutable::parse('2026-01-18 10:00:00', 'Europe/Berlin')->utc(),
            'kind' => ServiceRecurrenceException::KIND_CANCEL,
        ]);
        ServiceRecurrenceException::query()->create([
            'service_id' => $service->id,
            'original_starts_at' => CarbonImmutable::parse('2026-01-25 10:00:00', 'Europe/Berlin')->utc(),
            'kind' => ServiceRecurrenceException::KIND_MOVE,
            'starts_at' => CarbonImmutable::parse('2026-01-26 10:00:00', 'Europe/Berlin')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-01-26 11:00:00', 'Europe/Berlin')->utc(),
        ]);

        $result = app(RecurrenceService::class)->expand($service);
        self::assertCount(3, $result->occurrences);
        self::assertSame('2026-01-04 10:00', $result->occurrences[0]->startsAt->setTimezone('Europe/Berlin')->format('Y-m-d H:i'));
        self::assertSame('2026-01-13 15:00', $result->occurrences[1]->startsAt->setTimezone('Europe/Berlin')->format('Y-m-d H:i'));
        self::assertTrue($result->occurrences[1]->isExplicitAddition);
        self::assertSame('2026-01-26 10:00', $result->occurrences[2]->startsAt->setTimezone('Europe/Berlin')->format('Y-m-d H:i'));
        self::assertSame('20260125T100000', $result->occurrences[2]->recurrenceId);
        self::assertTrue($result->occurrences[2]->isException);
    }

    public function test_missing_holiday_coverage_is_reported_and_does_not_claim_complete_exclusion(): void
    {
        $service = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2030-03-03 10:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;COUNT=2',
            'exclude_school_holidays' => true,
            'school_holiday_state' => 'BW',
        ]);

        $result = app(RecurrenceService::class)->expand($service);

        self::assertCount(2, $result->occurrences);
        self::assertFalse($result->coverageComplete);
        self::assertNotEmpty($result->warnings);
    }

    public function test_public_holiday_exclusion_and_series_identity_survive_dst(): void
    {
        $service = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-03-22 10:00:00', 'Europe/Berlin')->utc(),
            'end' => CarbonImmutable::parse('2026-03-22 11:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
            'exclude_public_holidays' => true,
            'school_holiday_state' => 'BW',
        ]);
        CalendarHolidayCoverage::query()->create(['state' => 'BW', 'year' => 2026, 'kind' => 'public', 'source' => 'test']);
        PublicHoliday::query()->create(['state' => 'BW', 'name' => 'Testfeiertag', 'date' => '2026-03-29', 'source' => 'test']);

        $result = app(RecurrenceService::class)->expand($service);

        self::assertCount(2, $result->occurrences);
        self::assertSame('20260322T100000', $result->occurrences[0]->recurrenceId);
        self::assertSame('20260405T100000', $result->occurrences[1]->recurrenceId);
        self::assertSame('2026-04-05 10:00', $result->occurrences[1]->startsAt->setTimezone('Europe/Berlin')->format('Y-m-d H:i'));
        self::assertSame('08:00', $result->occurrences[1]->startsAt->utc()->format('H:i'));
    }

    public function test_unscheduled_service_yields_single_occurrence(): void
    {
        $service = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-05-03 10:00:00', 'Europe/Berlin')->utc(),
            'rrule' => '',
        ]);

        $result = app(RecurrenceService::class)->expand($service);

        self::assertCount(1, $result->occurrences);
        self::assertSame('20260503T100000', $result->occurrences[0]->recurrenceId);
    }

    /**
     * Prüft, dass der Zeitraumfilter die tatsächlichen Zeiten verschobener Vorkommen verwendet.
     */
    public function test_period_filter_uses_effective_occurrence_times(): void
    {
        $service = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;COUNT=4',
        ]);
        $exceptions = app(RecurrenceExceptionService::class);
        $exceptions->moveOccurrence(
            $service,
            CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            CarbonImmutable::parse('2026-06-25 15:00:00', 'Europe/Berlin')->utc(),
            CarbonImmutable::parse('2026-06-25 16:00:00', 'Europe/Berlin')->utc(),
        );
        $exceptions->moveOccurrence(
            $service,
            CarbonImmutable::parse('2026-06-21 10:00:00', 'Europe/Berlin')->utc(),
            CarbonImmutable::parse('2026-07-05 15:00:00', 'Europe/Berlin')->utc(),
            CarbonImmutable::parse('2026-07-05 16:00:00', 'Europe/Berlin')->utc(),
        );

        $result = app(RecurrenceService::class)->expand(
            $service->fresh() ?? $service,
            CarbonImmutable::parse('2026-06-20 00:00:00', 'Europe/Berlin')->utc(),
            CarbonImmutable::parse('2026-07-01 00:00:00', 'Europe/Berlin')->utc(),
        );

        $starts = array_map(
            static fn (RecurrenceOccurrence $occurrence): string => $occurrence->startsAt->setTimezone('Europe/Berlin')->format('Y-m-d H:i'),
            $result->occurrences,
        );
        self::assertSame(['2026-06-25 15:00', '2026-06-28 10:00'], $starts);
        self::assertSame('20260607T100000', $result->occurrences[0]->recurrenceId);
        self::assertNotContains('20260621T100000', array_map(
            static fn (RecurrenceOccurrence $occurrence): string => $occurrence->recurrenceId,
            $result->occurrences,
        ));
    }
}
