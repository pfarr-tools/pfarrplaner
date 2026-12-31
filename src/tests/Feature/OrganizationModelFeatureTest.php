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

use App\Models\District;
use App\Models\Organization;
use App\Models\Parish;
use App\Models\People\User;
use App\Models\Places\City;
use App\Services\OrganizationBackfillService;
use App\Services\OrganizationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft Organisations-Backfill, zeitliche Zuständigkeiten, Vertretungen und Fusionen.
 */
class OrganizationModelFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_maps_cities_parishes_hierarchy_and_assignments_idempotently(): void
    {
        $parent = City::factory()->createOne(['name' => 'Gesamtgemeinde', 'is_org' => true]);
        $child = City::factory()->createOne(['name' => 'Gemeinde', 'official_name' => 'Ev. Gemeinde Test', 'is_org' => false, 'parent_id' => $parent->id]);
        $user = User::factory()->createOne();
        $user->cities()->attach($child->id, ['permission' => 'r']);
        $parish = Parish::factory()->createOne(['city_id' => $child->id, 'name' => 'Pfarramt Gemeinde']);
        $parishUser = User::factory()->createOne();
        $parish->users()->attach($parishUser->id);

        $backfill = app(OrganizationBackfillService::class);
        $backfill->backfill();
        $organizationCount = Organization::query()->count();
        $districtCount = District::query()->count();
        $backfill->backfill();

        self::assertSame($organizationCount, Organization::query()->count());
        self::assertSame($districtCount, District::query()->count());
        $parentOrg = Organization::forCity($parent);
        $childOrg = Organization::forCity($child);
        self::assertNotNull($parentOrg);
        self::assertNotNull($childOrg);
        self::assertSame('association', $parentOrg->type);
        self::assertSame('Ev. Gemeinde Test', $childOrg->legal_name);
        self::assertTrue($parentOrg->children()->whereKey($childOrg->id)->exists());
        self::assertSame($childOrg->id, Organization::query()->activeAt(CarbonImmutable::parse('2026-06-01'))->whereKey($childOrg->id)->value('id'));

        $district = District::query()->where('legacy_parish_id', $parish->id)->firstOrFail();
        self::assertTrue($district->organizations()->whereKey($childOrg->id)->exists());
        $this->assertDatabaseHas('organization_user', [
            'organization_id' => $childOrg->id,
            'user_id' => $user->id,
            'role' => 'member',
        ]);
        $this->assertDatabaseHas('district_user', [
            'district_id' => $district->id,
            'user_id' => $parishUser->id,
            'role' => 'member',
        ]);
    }

    public function test_temporal_deputy_and_merge_preserve_history_and_carry_active_users(): void
    {
        $oldCity = City::factory()->createOne();
        $newCity = City::factory()->createOne();
        Parish::factory()->createOne(['city_id' => $oldCity->id]);
        Parish::factory()->createOne(['city_id' => $newCity->id]);
        app(OrganizationBackfillService::class)->backfill();
        $old = Organization::forCity($oldCity);
        $new = Organization::forCity($newCity);
        self::assertNotNull($old);
        self::assertNotNull($new);
        $member = User::factory()->createOne();
        $deputy = User::factory()->createOne();
        $service = app(OrganizationService::class);
        $service->assign($old, $member, 'member', CarbonImmutable::parse('2026-01-01'));
        $service->assign($old, $deputy, 'deputy', CarbonImmutable::parse('2026-02-01'), CarbonImmutable::parse('2026-03-01'));

        self::assertTrue($service->activeUsers($old, 'deputy', CarbonImmutable::parse('2026-02-15'))->contains('id', $deputy->id));
        self::assertFalse($service->activeUsers($old, 'deputy', CarbonImmutable::parse('2026-04-15'))->contains('id', $deputy->id));

        $effective = CarbonImmutable::parse('2026-06-01');
        $carried = $service->merge($old, $new, $effective);
        $old->refresh();
        $new->refresh();

        self::assertSame($new->id, $old->successor_organization_id);
        self::assertSame('2026-06-01', $old->valid_to?->toDateString());
        self::assertGreaterThanOrEqual(1, $carried);
        self::assertTrue($service->activeUsers($old, 'member', CarbonImmutable::parse('2026-05-31'))->contains('id', $member->id));
        self::assertTrue($service->activeUsers($new, 'member', CarbonImmutable::parse('2026-06-01'))->contains('id', $member->id));
    }
}
