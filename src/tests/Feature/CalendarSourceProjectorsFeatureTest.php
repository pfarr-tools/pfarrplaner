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
use App\Models\Leave\Absence;
use App\Models\Leave\Replacement;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Rites\Baptism;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Service;
use App\Models\Tag;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Prüft die Projectors der bestehenden fachlichen Kalenderquellen.
 */
class CalendarSourceProjectorsFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['calendar.auto_project' => false]);
        Storage::fake();
        foreach (range((int) date('Y') - 2, (int) date('Y') + 2) as $year) {
            Storage::put("liturgy/{$year}.json", '{}');
        }
        Storage::put('liturgy/.json', '{}');
        foreach (['gd-bearbeiten', 'gd-allgemein-bearbeiten'] as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }
    }

    public function test_projectors_create_entries_for_services_absences_and_rites_without_duplicate_mains(): void
    {
        $city = City::factory()->createOne();
        $service = Service::factory()->createOne([
            'city_id' => $city->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin'),
        ]);
        $participant = User::factory()->createOne();
        $service->participants()->attach($participant->id, ['category' => 'P']);
        $tag = Tag::factory()->createOne();
        $service->tags()->attach($tag->id);

        $absence = Absence::factory()->createOne([
            'from' => '2026-07-01',
            'to' => '2026-07-03',
        ]);
        $replacementUser = User::factory()->createOne();
        $replacement = Replacement::factory()->createOne([
            'absence_id' => $absence->id,
            'from' => '2026-07-01',
            'to' => '2026-07-03',
        ]);
        $replacement->users()->attach($replacementUser->id);

        Baptism::factory()->createOne([
            'service_id' => $service->id,
            'appointment' => '20.05.2026 16:00',
        ]);
        Funeral::factory()->createOne([
            'service_id' => $service->id,
            'appointment' => '21.05.2026 15:00',
        ]);
        Wedding::factory()->createOne([
            'service_id' => $service->id,
            'appointment' => '22.05.2026 17:00',
        ]);

        $projection = app(CalendarProjectionService::class);
        $result = $projection->projectAll();

        self::assertSame(8, $result->inserted);
        self::assertSame(8, CalendarEntry::query()->count());
        self::assertSame(1, CalendarEntry::query()->where('source_type', 'service')->where('source_key', '')->count());
        self::assertSame(2, CalendarEntry::query()->where('source_type', 'baptism')->count());
        self::assertSame(2, CalendarEntry::query()->where('source_type', 'funeral')->count());
        self::assertSame(2, CalendarEntry::query()->where('source_type', 'wedding')->count());
        self::assertSame(1, CalendarEntry::query()->where('source_type', 'absence')->count());
        self::assertSame(0, CalendarEntry::query()->whereIn('source_type', ['baptism', 'funeral', 'wedding'])->where('source_key', '')->count());

        $serviceEntry = CalendarEntry::query()->where('source_type', 'service')->firstOrFail();
        self::assertSame('PUBLIC', $serviceEntry->visibility->name);
        self::assertSame('Europe/Berlin', $serviceEntry->timezone);
        self::assertTrue($serviceEntry->users()->whereKey($participant->id)->exists());
        self::assertTrue($serviceEntry->cities()->whereKey($city->id)->exists());
        self::assertTrue($serviceEntry->tags()->whereKey($tag->id)->exists());

        $absenceEntry = CalendarEntry::query()->where('source_type', 'absence')->firstOrFail();
        self::assertTrue($absenceEntry->all_day);
        self::assertSame('PRIVATE', $absenceEntry->visibility->name);
        $this->assertDatabaseHas('calendar_entry_user', [
            'calendar_entry_id' => $absenceEntry->id,
            'user_id' => $absence->user_id,
            'role' => 'absent',
        ]);
        $this->assertDatabaseHas('calendar_entry_user', [
            'calendar_entry_id' => $absenceEntry->id,
            'user_id' => $replacementUser->id,
            'role' => 'replacement',
        ]);

        $second = $projection->projectAll();
        self::assertFalse($second->hasChanges());
    }

    public function test_relation_change_in_service_triggers_reprojection(): void
    {
        $service = Service::factory()->createOne();
        $projection = app(CalendarProjectionService::class);
        $projection->projectAll('service');
        $entry = CalendarEntry::query()->where('source_type', 'service')->firstOrFail();
        self::assertSame(1, $entry->revision);

        $tag = Tag::factory()->createOne();
        $service->tags()->attach($tag->id);
        $result = $projection->projectSource('service', (string) $service->id);

        self::assertSame(1, $result->updated);
        $fresh = $entry->fresh();
        self::assertNotNull($fresh);
        self::assertSame(2, $fresh->revision);
        self::assertTrue($fresh->tags()->whereKey($tag->id)->exists());
    }
}
