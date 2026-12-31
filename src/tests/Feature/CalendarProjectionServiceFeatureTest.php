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

use App\Calendar\Contracts\CalendarProjector;
use App\Calendar\Data\CalendarEntryData;
use App\Calendar\Services\CalendarProjectionService;
use App\Models\Calendar\CalendarEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * Prüft idempotente Projektion, Drift-Erkennung und Reparatur des Kalenders.
 */
class CalendarProjectionServiceFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['calendar.projectors' => [FakeCalendarProjector::class]]);
        FakeCalendarProjector::$entries = [];
    }

    public function test_projection_is_idempotent_and_preserves_revision_and_uuid(): void
    {
        FakeCalendarProjector::$entries = [$this->entry('1', 'Erster')];
        $service = app(CalendarProjectionService::class);

        $first = $service->projectAll('service');
        self::assertSame(1, $first->inserted);
        $row = CalendarEntry::query()->firstOrFail();
        self::assertSame(1, $row->revision);
        $originalUuid = $row->uuid;
        $originalHash = $row->content_hash;

        $second = $service->projectAll('service');
        self::assertSame(0, $second->totalChanges());
        self::assertSame(1, $second->unchanged);
        $fresh = $row->fresh();
        self::assertNotNull($fresh);
        self::assertSame(1, $fresh->revision);
        self::assertSame($originalUuid, $fresh->uuid);
        self::assertSame($originalHash, $fresh->content_hash);
    }

    public function test_projection_updates_changed_entries_and_deletes_stale_entries(): void
    {
        FakeCalendarProjector::$entries = [
            $this->entry('1', 'Alt', ''),
            $this->entry('1', 'Zusatz', 'extra'),
            $this->entry('2', 'Bleibt', ''),
        ];
        $service = app(CalendarProjectionService::class);
        $service->projectAll('service');
        $changed = CalendarEntry::query()->where('source_id', '1')->where('source_key', '')->firstOrFail();
        $untouched = CalendarEntry::query()->where('source_id', '2')->firstOrFail();
        $changedUuid = $changed->uuid;
        $untouchedUuid = $untouched->uuid;

        FakeCalendarProjector::$entries = [
            $this->entry('1', 'Neu', ''),
            $this->entry('2', 'Bleibt', ''),
        ];
        $result = $service->projectAll('service');

        self::assertSame(1, $result->updated);
        self::assertSame(1, $result->deleted);
        self::assertSame(1, $result->unchanged);
        $updated = CalendarEntry::query()->where('source_id', '1')->where('source_key', '')->firstOrFail();
        self::assertSame('Neu', $updated->title);
        self::assertSame(2, $updated->revision);
        self::assertSame($changedUuid, $updated->uuid);
        $still = CalendarEntry::query()->where('source_id', '2')->firstOrFail();
        self::assertSame(1, $still->revision);
        self::assertSame($untouchedUuid, $still->uuid);
        self::assertSame(2, CalendarEntry::query()->count());
    }

    public function test_verify_reports_drift_without_modifying_and_repair_fixes_it(): void
    {
        FakeCalendarProjector::$entries = [$this->entry('1', 'Soll')];
        $service = app(CalendarProjectionService::class);
        $missing = $service->verify('service');
        self::assertSame(1, $missing->inserted);
        self::assertSame(0, CalendarEntry::query()->count());

        $verify = $this->artisan('calendar:verify', ['--type' => 'service']);
        self::assertInstanceOf(PendingCommand::class, $verify);
        $verify->assertExitCode(1);
        $verify->run();
        $repair = $this->artisan('calendar:repair', ['--type' => 'service']);
        self::assertInstanceOf(PendingCommand::class, $repair);
        $repair->assertExitCode(0);
        $repair->run();
        self::assertSame(1, CalendarEntry::query()->count());
        $verifyAgain = $this->artisan('calendar:verify', ['--type' => 'service']);
        self::assertInstanceOf(PendingCommand::class, $verifyAgain);
        $verifyAgain->assertExitCode(0);
        $verifyAgain->run();
    }

    public function test_rebuild_command_can_project_a_single_source(): void
    {
        FakeCalendarProjector::$entries = [
            $this->entry('1', 'Eins'),
            $this->entry('2', 'Zwei'),
        ];

        $rebuild = $this->artisan('calendar:rebuild', ['--type' => 'service', '--source' => '2']);
        self::assertInstanceOf(PendingCommand::class, $rebuild);
        $rebuild->assertExitCode(0);
        $rebuild->run();
        self::assertSame(1, CalendarEntry::query()->where('source_id', '2')->count());
        self::assertSame(0, CalendarEntry::query()->where('source_id', '1')->count());
    }

    private function entry(string $sourceId, string $title, string $key = ''): CalendarEntryData
    {
        return CalendarEntryData::fromArray([
            'source_type' => 'service',
            'source_id' => $sourceId,
            'source_key' => $key,
            'type' => 'service',
            'title' => $title,
            'starts_at' => CarbonImmutable::parse('2026-05-03 10:00:00', 'Europe/Berlin'),
            'ends_at' => CarbonImmutable::parse('2026-05-03 11:00:00', 'Europe/Berlin'),
        ]);
    }
}

/**
 * Deterministischer Projector für Projektionstests.
 */
class FakeCalendarProjector implements CalendarProjector
{
    /** @var list<CalendarEntryData> */
    public static array $entries = [];

    public function sourceType(): string
    {
        return 'service';
    }

    /** @return list<CalendarEntryData> */
    public function projectAll(): array
    {
        return self::$entries;
    }

    /** @return list<CalendarEntryData> */
    public function projectSource(string $sourceId): array
    {
        return array_values(array_filter(
            self::$entries,
            static fn (CalendarEntryData $entry): bool => $entry->sourceId === $sourceId,
        ));
    }
}
