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

use App\Calendar\Data\CalendarAccessContext;
use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Services\CalendarQueryService;
use App\Models\Calendar\CalendarEntry;
use App\Models\Organization;
use App\Models\Places\City;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft Kalenderfilter über stabile Organisationsidentitäten.
 */
class OrganizationCalendarFilterFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_query_filters_by_organization_identity_and_keeps_legacy_mapping(): void
    {
        $city = City::factory()->createOne();
        $organization = Organization::query()->create([
            'name' => 'Gemeinde',
            'type' => 'parish',
            'legacy_city_id' => $city->id,
        ]);
        $entry = new CalendarEntry;
        $entry->fill([
            'source_type' => 'service',
            'source_id' => '1',
            'source_key' => '',
            'type' => 'service',
            'title' => 'Gottesdienst',
            'starts_at' => CarbonImmutable::parse('2026-06-10 10:00', 'Europe/Berlin')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-06-10 11:00', 'Europe/Berlin')->utc(),
            'visibility' => CalendarEntryVisibility::PUBLIC,
            'content_hash' => hash('sha256', 'service-1'),
        ]);
        $entry->save();
        $entry->cities()->sync([$city->id]);

        $query = new CalendarQuery(
            start: CarbonImmutable::parse('2026-06-01', 'Europe/Berlin')->utc(),
            end: CarbonImmutable::parse('2026-06-30', 'Europe/Berlin')->utc(),
            organizationIds: [$organization->id],
        );
        $service = app(CalendarQueryService::class);
        $result = $service->query($query, CalendarAccessContext::guest());

        self::assertCount(1, $result);
        self::assertSame($entry->uuid, $result->first()?->uuid);
        self::assertSame($city->id, Organization::forCity($city)?->legacy_city_id);
    }
}
