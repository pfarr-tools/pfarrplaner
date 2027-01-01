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
use App\Models\Calendar\CalendarEntry;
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
 * Prüft Ferienimport, Neuprojektion und Exportbegrenzung bei Ferienregeln.
 */
class HolidayImportAndProjectionFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['calendar.auto_project' => false]);
        Storage::fake();
        foreach (range((int) date('Y') - 2, (int) date('Y') + 6) as $year) {
            Storage::put("liturgy/{$year}.json", '{"Tage":[]}');
        }
        Storage::put('liturgy/.json', '{"Tage":[]}');
    }

    public function test_import_updates_coverage_projections_and_occurrences(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-01 12:00:00', 'Europe/Berlin'));
        $service = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-06-07 08:00:00', 'UTC'),
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
            'exclude_school_holidays' => true,
            'school_holiday_state' => 'BW',
        ]);
        CarbonImmutable::setTestNow();
        $projection = app(CalendarProjectionService::class);
        $projection->projectSource('service', (string) $service->id);
        $entry = CalendarEntry::query()->where('source_type', 'service')->firstOrFail();
        self::assertSame([], $entry->metadata['exdates'] ?? []);
        self::assertSame(3, Occurence::query()->where('service_id', $service->id)->count());

        $file = tempnam(sys_get_temp_dir(), 'holidays');
        self::assertIsString($file);
        file_put_contents($file, json_encode([
            'source' => 'test-2026.1',
            'states' => ['BW' => ['2026' => [
                'school' => [[
                    'name' => 'Sommerferien',
                    'starts_on' => '2026-06-13',
                    'ends_on' => '2026-06-15',
                ]],
            ]]],
        ], JSON_THROW_ON_ERROR));
        try {
            self::assertSame(0, Artisan::call('calendar:holidays:import', ['file' => $file]));
            self::assertStringContainsString(
                'Importiert: 1 Ferienzeiträume, 0 Feiertage, 1 Abdeckungsnachweise.',
                Artisan::output(),
            );
        } finally {
            @unlink($file);
        }

        self::assertSame(1, SchoolHolidayPeriod::query()->count());
        self::assertSame('test-2026.1', CalendarHolidayCoverage::query()->firstOrFail()->source);
        self::assertSame(2, Occurence::query()->where('service_id', $service->id)->count());
        $fresh = CalendarEntry::query()->where('source_type', 'service')->firstOrFail();
        self::assertSame(['20260614T100000'], $fresh->metadata['exdates'] ?? []);
    }

    public function test_unbounded_series_with_holiday_rules_gets_finite_export_horizon(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-01 12:00:00', 'Europe/Berlin'));
        $service = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-06-07 08:00:00', 'UTC'),
            'rrule' => 'FREQ=WEEKLY',
            'exclude_school_holidays' => true,
            'school_holiday_state' => 'BW',
        ]);
        CalendarHolidayCoverage::query()->create([
            'state' => 'BW', 'year' => 2026, 'kind' => 'school', 'source' => 'test',
        ]);
        self::assertSame(0, Artisan::call('calendar:rebuild', ['--type' => 'service']));
        CarbonImmutable::setTestNow();

        $entry = CalendarEntry::query()->where('source_type', 'service')->firstOrFail();
        $rule = $entry->metadata['rrule'] ?? '';
        self::assertIsString($rule);
        self::assertStringContainsString(';UNTIL=', $rule);
    }
}
