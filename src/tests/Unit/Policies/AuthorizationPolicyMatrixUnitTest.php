<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace Tests\Unit\Policies;

use App\Models\Calendar\Day;
use App\Models\Leave\Poolmaster;
use App\Models\Liturgy\Text;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Seating\SeatingRow;
use App\Models\Seating\SeatingSection;
use App\Models\Sermon;
use App\Models\Service;
use App\Models\ServiceGroup;
use App\Models\Tag;
use App\Policies\CalendarPolicy;
use App\Policies\CustomAdChannelPolicy;
use App\Policies\DayPolicy;
use App\Policies\PoolmasterPolicy;
use App\Policies\SeatingRowPolicy;
use App\Policies\SeatingSectionPolicy;
use App\Policies\SermonPolicy;
use App\Policies\ServiceGroupPolicy;
use App\Policies\TagPolicy;
use App\Policies\TextPolicy;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Regression coverage for policies without a dedicated test class.
 */
class AuthorizationPolicyMatrixUnitTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Calendar printing is denied to regular users but allowed by the super-admin override.
     */
    public function test_calendar_gate_respects_regular_user_denial_and_super_admin_override(): void
    {
        $user = User::factory()->create();
        $policy = new CalendarPolicy;

        self::assertTrue($policy->month());
        self::assertTrue($policy->printsetup());
        self::assertFalse(Gate::forUser($user)->allows('calendar.print'));

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        self::assertTrue(Gate::forUser($superAdmin)->allows('calendar.print'));
    }

    /**
     * The custom advertisement channel remains explicitly unavailable.
     */
    public function test_custom_advertisement_channel_is_denied_for_all_actions(): void
    {
        $policy = new CustomAdChannelPolicy;
        $user = User::factory()->create();

        self::assertFalse($policy->viewAny($user));
        self::assertFalse($policy->view($user, null));
        self::assertFalse($policy->create($user));
        self::assertFalse($policy->update($user, null));
        self::assertFalse($policy->delete($user, null));
        self::assertFalse($policy->restore($user, null));
        self::assertFalse($policy->forceDelete($user, null));
    }

    /**
     * Day deletion is restricted to globally privileged administrators.
     */
    public function test_day_policy_allows_read_and_write_but_limits_deletion(): void
    {
        $user = User::factory()->create();
        $day = new Day;
        $policy = new DayPolicy;

        self::assertTrue($policy->view($user, $day));
        self::assertTrue($policy->create($user));
        self::assertTrue($policy->update($user, $day));
        self::assertFalse($policy->delete($user, $day));
        self::assertFalse($policy->restore($user, $day));
        self::assertFalse($policy->forceDelete($user, $day));

        $user->assignRole(RoleService::ROLE_ADMIN);
        self::assertTrue($policy->delete($user, $day));
        self::assertTrue($policy->restore($user, $day));
        self::assertTrue($policy->forceDelete($user, $day));
    }

    /**
     * Poolmasters may edit their own entry, while unrelated users may not.
     */
    public function test_poolmaster_policy_checks_ownership_and_denies_restore(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $poolmaster = Poolmaster::factory()->create(['user_id' => $owner->id]);
        $policy = new PoolmasterPolicy;

        self::assertTrue($policy->update($owner, $poolmaster));
        self::assertTrue($policy->delete($owner, $poolmaster));
        self::assertFalse($policy->update($otherUser, $poolmaster));
        self::assertFalse($policy->delete($otherUser, $poolmaster));
        self::assertFalse($policy->restore($owner, $poolmaster));
        self::assertFalse($policy->forceDelete($owner, $poolmaster));
    }

    /**
     * Seating rows and sections inherit the location's city permission.
     */
    public function test_seating_policy_follows_location_city_access(): void
    {
        $city = City::factory()->create();
        $location = Location::factory()->create(['city_id' => $city->id]);
        $section = SeatingSection::factory()->create(['location_id' => $location->id]);
        $row = SeatingRow::factory()->create(['seating_section_id' => $section->id]);
        $user = User::factory()->create();
        $outsider = User::factory()->create();
        $user->givePermissionTo('kirche-bearbeiten');
        $user->cities()->attach($city->id, ['permission' => 'a']);

        self::assertTrue((new SeatingSectionPolicy)->update($user, $section));
        self::assertTrue((new SeatingRowPolicy)->update($user, $row));
        self::assertFalse((new SeatingSectionPolicy)->update($outsider, $section));
        self::assertFalse((new SeatingRowPolicy)->update($outsider, $row));
    }

    /**
     * Sermons are editable only when they have at least one authorized service.
     */
    public function test_sermon_policy_denies_unlinked_sermons(): void
    {
        $user = User::factory()->create();
        $sermon = Sermon::query()->create(['title' => 'Unverknüpfte Predigt']);

        self::assertFalse((new SermonPolicy)->update($user, $sermon));
    }

    /**
     * A sermon is editable when every linked service is editable by the user.
     */
    public function test_sermon_policy_allows_user_with_service_city_access(): void
    {
        $city = City::factory()->create();
        $user = User::factory()->create();
        $user->givePermissionTo('gd-bearbeiten');
        $user->cities()->attach($city->id, ['permission' => 'w']);
        $sermon = Sermon::query()->create(['title' => 'Predigt']);
        $service = Service::factory()->create(['city_id' => $city->id]);
        $service->update(['sermon_id' => $sermon->id]);

        self::assertDatabaseHas('services', ['id' => $service->id, 'sermon_id' => $sermon->id]);
        self::assertTrue($user->hasPermissionTo('gd-bearbeiten'));
        self::assertTrue($user->can('update', $service));
        $sermon->unsetRelation('services');
        self::assertTrue((new SermonPolicy)->update($user, $sermon));

        $otherCity = City::factory()->create();
        $unauthorizedService = Service::factory()->create(['city_id' => $otherCity->id]);
        $unauthorizedService->update(['sermon_id' => $sermon->id]);
        self::assertNotNull($unauthorizedService->id);
        $sermon->unsetRelation('services');
        self::assertFalse((new SermonPolicy)->update($user, $sermon));
    }

    /**
     * Globally shared catalogue policies allow authenticated principals.
     */
    public function test_shared_catalogue_policies_allow_authenticated_users(): void
    {
        $user = User::factory()->create();
        $group = new ServiceGroup;
        $tag = new Tag;
        $text = new Text;

        self::assertTrue((new ServiceGroupPolicy)->viewAny($user));
        self::assertTrue((new ServiceGroupPolicy)->create($user));
        self::assertTrue((new ServiceGroupPolicy)->update($user, $group));
        self::assertTrue((new ServiceGroupPolicy)->delete($user, $group));
        self::assertTrue((new TagPolicy)->viewAny($user));
        self::assertTrue((new TagPolicy)->create($user));
        self::assertTrue((new TagPolicy)->update($user, $tag));
        self::assertTrue((new TagPolicy)->delete($user, $tag));
        self::assertTrue((new TextPolicy)->viewAny($user));
        self::assertTrue((new TextPolicy)->view($user, $text));
        self::assertTrue((new TextPolicy)->create($user));
        self::assertTrue((new TextPolicy)->update($user, $text));
        self::assertTrue((new TextPolicy)->delete($user, $text));
    }
}
