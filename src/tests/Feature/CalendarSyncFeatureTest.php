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
use App\Calendar\Services\CalendarSyncService;
use App\Models\Calendar\CalendarEntry;
use App\Models\Calendar\CalendarEntryChange;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Prüft Änderungshistorie, Tombstones, Sync-Tokens und Kontextinvalidierung.
 */
class CalendarSyncFeatureTest extends TestCase
{
    use RefreshDatabase;

    private const FILTER_HASH = 'filter-hash';

    private const ACCESS_HASH = 'access-hash';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        foreach (range((int) date('Y') - 2, (int) date('Y') + 2) as $year) {
            Storage::put("liturgy/{$year}.json", '{}');
        }
        Storage::put('liturgy/.json', '{}');
    }

    public function test_changes_and_tombstones_are_recorded_and_synced_incrementally(): void
    {
        $service = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-08-02 10:00:00', 'Europe/Berlin'),
        ]);
        $projection = app(CalendarProjectionService::class);
        $projection->projectAll('service');

        self::assertDatabaseHas('calendar_entry_changes', [
            'source_type' => 'service',
            'source_id' => (string) $service->id,
            'change_type' => CalendarEntryChange::TYPE_CREATED,
        ]);
        $entry = CalendarEntry::query()->where('source_type', 'service')->firstOrFail();

        $syncService = app(CalendarSyncService::class);
        $initial = $syncService->issueToken('definition', 7, self::FILTER_HASH, self::ACCESS_HASH);

        $service->update(['special_location' => 'Neue Kapelle']);
        $projection->projectSource('service', (string) $service->id);
        self::assertDatabaseHas('calendar_entry_changes', [
            'entry_uuid' => $entry->uuid,
            'change_type' => CalendarEntryChange::TYPE_UPDATED,
        ]);

        $delta = $syncService->sync(
            $initial->token,
            'definition',
            7,
            self::FILTER_HASH,
            self::ACCESS_HASH,
            static fn (): bool => true,
        );
        self::assertFalse($delta->fullResyncRequired);
        self::assertCount(1, $delta->entries);
        self::assertSame($entry->uuid, $delta->entries[0]->uuid);
        self::assertSame([], $delta->removedUuids);
        self::assertNotSame($initial->token, $delta->syncToken);

        $empty = $syncService->sync(
            $delta->syncToken,
            'definition',
            7,
            self::FILTER_HASH,
            self::ACCESS_HASH,
            static fn (): bool => true,
        );
        self::assertSame([], $empty->entries);
        self::assertSame([], $empty->removedUuids);

        $service->delete();
        $projection->projectAll('service');
        self::assertDatabaseHas('calendar_entry_changes', [
            'entry_uuid' => $entry->uuid,
            'change_type' => CalendarEntryChange::TYPE_DELETED,
        ]);
        $tombstone = $syncService->sync(
            $empty->syncToken,
            'definition',
            7,
            self::FILTER_HASH,
            self::ACCESS_HASH,
            static fn (): bool => true,
        );
        self::assertSame([$entry->uuid], $tombstone->removedUuids);
        self::assertSame([], $tombstone->entries);
    }

    public function test_filter_or_access_or_token_changes_require_full_resync(): void
    {
        $syncService = app(CalendarSyncService::class);
        $token = $syncService->issueToken('connection', 3, self::FILTER_HASH, self::ACCESS_HASH);

        $wrongFilter = $syncService->sync(
            $token->token,
            'connection',
            3,
            'other-filter',
            self::ACCESS_HASH,
            static fn (): bool => true,
        );
        self::assertTrue($wrongFilter->fullResyncRequired);
        self::assertSame([], $wrongFilter->entries);

        $wrongAccess = $syncService->sync(
            $token->token,
            'connection',
            3,
            self::FILTER_HASH,
            'other-access',
            static fn (): bool => true,
        );
        self::assertTrue($wrongAccess->fullResyncRequired);

        $unknown = $syncService->sync(
            'unknown-token',
            'connection',
            3,
            self::FILTER_HASH,
            self::ACCESS_HASH,
            static fn (): bool => true,
        );
        self::assertTrue($unknown->fullResyncRequired);

        $token->forceFill(['expires_at' => now()->subMinute()])->save();
        $expired = $syncService->sync(
            $token->token,
            'connection',
            3,
            self::FILTER_HASH,
            self::ACCESS_HASH,
            static fn (): bool => true,
        );
        self::assertTrue($expired->fullResyncRequired);
    }

    public function test_entries_falling_out_of_filter_are_reported_as_removed(): void
    {
        $entry = new CalendarEntry;
        $entry->fill([
            'source_type' => 'service',
            'source_id' => '1',
            'source_key' => '',
            'type' => 'service',
            'title' => 'Sichtbar',
            'starts_at' => CarbonImmutable::parse('2026-09-01 10:00:00', 'Europe/Berlin')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-09-01 11:00:00', 'Europe/Berlin')->utc(),
            'content_hash' => hash('sha256', 'visible'),
        ]);
        $entry->save();
        CalendarEntryChange::query()->create([
            'entry_uuid' => $entry->uuid,
            'source_type' => 'service',
            'source_id' => '1',
            'source_key' => '',
            'change_type' => CalendarEntryChange::TYPE_CREATED,
            'revision' => 1,
            'changed_fields' => null,
            'occurred_at' => now(),
        ]);

        $syncService = app(CalendarSyncService::class);
        $token = $syncService->issueToken('definition', 1, self::FILTER_HASH, self::ACCESS_HASH, 0);
        $result = $syncService->sync(
            $token->token,
            'definition',
            1,
            self::FILTER_HASH,
            self::ACCESS_HASH,
            static fn (): bool => false,
        );
        self::assertSame([$entry->uuid], $result->removedUuids);
        self::assertSame([], $result->entries);
    }

    public function test_prune_removes_expired_tokens_and_old_changes(): void
    {
        $syncService = app(CalendarSyncService::class);
        $token = $syncService->issueToken('connection', 9, self::FILTER_HASH, self::ACCESS_HASH);
        $token->forceFill(['expires_at' => now()->subDay()])->save();
        CalendarEntryChange::query()->create([
            'entry_uuid' => 'old',
            'source_type' => 'service',
            'source_id' => '1',
            'source_key' => '',
            'change_type' => CalendarEntryChange::TYPE_DELETED,
            'revision' => 1,
            'changed_fields' => null,
            'occurred_at' => now()->subDays(40),
        ]);

        self::assertSame(2, $syncService->prune(30, 30));
        self::assertSame(0, CalendarEntryChange::query()->count());
    }
}
