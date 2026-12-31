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

use App\Calendar\Data\CalendarEntryData;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Support\CalendarSourceMap;
use App\Models\Calendar\CalendarEntry;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Models\Tag;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Prüft das zentrale Kalendereintragsmodell, seine Constraints und Beziehungen.
 */
class CalendarEntryModelFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_dto_hash_is_deterministic_and_changes_only_on_content_change(): void
    {
        $first = $this->makeData();
        $second = $this->makeData();
        $changed = $this->makeData(['title' => 'Andere Überschrift']);

        self::assertSame($first->contentHash(), $second->contentHash());
        self::assertNotSame($first->contentHash(), $changed->contentHash());
        self::assertSame(64, strlen($first->contentHash()));
    }

    public function test_entry_keeps_uuid_across_reprojection_and_applies_hash(): void
    {
        $entry = new CalendarEntry;
        $entry->applyData($this->makeData());
        $entry->save();
        $uuid = $entry->uuid;
        $hash = $entry->content_hash;

        $entry->applyData($this->makeData(['title' => 'Geändert']));
        $entry->save();

        $fresh = $entry->fresh();
        self::assertNotNull($fresh);
        self::assertSame($uuid, $fresh->uuid);
        self::assertNotSame($hash, $fresh->content_hash);
        self::assertSame('Geändert', $fresh->title);
    }

    public function test_source_tuple_is_unique(): void
    {
        $first = new CalendarEntry;
        $first->applyData($this->makeData());
        $first->save();

        $second = new CalendarEntry;
        $second->applyData($this->makeData());
        $this->expectException(QueryException::class);
        $second->save();
    }

    public function test_pivot_relations_store_roles_cities_locations_and_tags(): void
    {
        $entry = new CalendarEntry;
        $entry->applyData($this->makeData());
        $entry->save();

        $user = User::factory()->createOne();
        $city = City::factory()->createOne();
        $location = Location::factory()->createOne();
        $tag = Tag::factory()->createOne();

        $entry->users()->attach($user->id, ['role' => 'pastor']);
        $entry->cities()->attach($city->id);
        $entry->locations()->attach($location->id);
        $entry->tags()->attach($tag->id);

        $fresh = CalendarEntry::query()->with(['users', 'cities', 'locations', 'tags'])->findOrFail($entry->id);
        $this->assertDatabaseHas('calendar_entry_user', [
            'calendar_entry_id' => $entry->id,
            'user_id' => $user->id,
            'role' => 'pastor',
        ]);
        self::assertTrue($fresh->cities->contains('id', $city->id));
        self::assertTrue($fresh->locations->contains('id', $location->id));
        self::assertTrue($fresh->tags->contains('id', $tag->id));
    }

    public function test_between_scope_uses_overlap_semantics_and_visibility_filter(): void
    {
        $public = new CalendarEntry;
        $public->applyData($this->makeData(['visibility' => CalendarEntryVisibility::PUBLIC]));
        $public->save();

        $private = new CalendarEntry;
        $private->applyData($this->makeData(['source_id' => '2', 'visibility' => CalendarEntryVisibility::PRIVATE]));
        $private->save();

        $start = CarbonImmutable::parse('2026-03-04 09:00:00', 'Europe/Berlin');
        $end = CarbonImmutable::parse('2026-03-04 10:00:00', 'Europe/Berlin');

        self::assertSame(2, CalendarEntry::query()->between($start, $end)->count());
        self::assertSame(1, CalendarEntry::query()->between($start, $end)->visible(CalendarEntryVisibility::PUBLIC)->count());
    }

    public function test_source_map_uses_stable_aliases_only(): void
    {
        self::assertSame('service', CalendarSourceMap::aliasFor(Service::class));
        self::assertSame(Service::class, CalendarSourceMap::modelFor('service'));
        $this->expectException(InvalidArgumentException::class);
        CalendarSourceMap::aliasFor(\stdClass::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeData(array $overrides = []): CalendarEntryData
    {
        return CalendarEntryData::fromArray(array_merge([
            'source_type' => 'service',
            'source_id' => '42',
            'source_key' => '',
            'type' => 'service',
            'title' => 'Gottesdienst',
            'description' => 'Beschreibung',
            'location' => 'Kirche',
            'starts_at' => CarbonImmutable::parse('2026-03-04 10:00:00', 'Europe/Berlin'),
            'ends_at' => CarbonImmutable::parse('2026-03-04 11:00:00', 'Europe/Berlin'),
            'all_day' => false,
            'timezone' => 'Europe/Berlin',
            'busy' => true,
            'visibility' => CalendarEntryVisibility::PUBLIC,
            'categories' => ['Gottesdienst'],
            'metadata' => ['b' => 2, 'a' => 1],
        ], $overrides));
    }
}
