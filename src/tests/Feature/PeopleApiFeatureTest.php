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

use App\Models\People\User;
use App\Models\Places\City;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PeopleApiFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return void
     */
    public function test_search_returns_users_matching_name()
    {
        $city = City::factory()->create();
        $requester = User::factory()->create();
        $requester->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $requester->cities()->attach($city->id);

        $other = User::factory()->create(['first_name' => 'Brigitte', 'last_name' => 'Musterfrau']);

        $response = $this->actingAs($requester, 'api')
            ->postJson(route('api.people.search', ['searchString' => 'Brigitte']));

        $response->assertOk();
        /** @var list<array<string, mixed>> $people People returned by the search endpoint. */
        $people = $response->json();
        $ids = collect($people)->pluck('id');
        $this->assertTrue($ids->contains($other->id));
    }

    /**
     * @return void
     */
    public function test_search_excludes_users_already_in_requester_city()
    {
        $city = City::factory()->create();
        $requester = User::factory()->create();
        $requester->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $requester->cities()->attach($city->id);

        $inCity = User::factory()->create(['first_name' => 'Sichtbar', 'last_name' => 'Person']);
        $inCity->cityScopes()->attach($city->id);

        $response = $this->actingAs($requester, 'api')
            ->postJson(route('api.people.search', ['searchString' => 'Sichtbar']));

        $response->assertOk();
        /** @var list<array<string, mixed>> $people People returned by the search endpoint. */
        $people = $response->json();
        $ids = collect($people)->pluck('id');
        $this->assertFalse($ids->contains($inCity->id));
    }

    /**
     * @return void
     */
    public function test_search_allows_authenticated_users_without_create_permission()
    {
        $city = City::factory()->create();
        $requester = User::factory()->create();
        $requester->cities()->attach($city->id);

        $other = User::factory()->create(['first_name' => 'Gesucht', 'last_name' => 'Person']);

        $response = $this->actingAs($requester, 'api')
            ->postJson(route('api.people.search', ['searchString' => 'Gesucht']));

        $response->assertOk();
        /** @var list<array<string, mixed>> $people People returned by the search endpoint. */
        $people = $response->json();
        $this->assertTrue(collect($people)->pluck('id')->contains($other->id));
    }

    /**
     * @return void
     */
    public function test_search_requires_auth()
    {
        $response = $this->postJson(route('api.people.search', ['searchString' => 'test']));
        $response->assertUnauthorized();
    }

    /**
     * @return void
     */
    public function test_activate_adds_user_to_city_scope()
    {
        $city = City::factory()->create();
        $requester = User::factory()->create();
        $requester->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $requester->cities()->attach($city->id);

        $target = User::factory()->create();

        $response = $this->actingAs($requester, 'api')
            ->postJson(route('api.people.activate', ['user' => $target->id, 'city' => $city->id]));

        $response->assertOk();
        /** @var User $activatedUser Reloaded target after activation. */
        $activatedUser = $target->fresh();
        $this->assertTrue($activatedUser->cityScopes()->where('city_id', $city->id)->exists());
    }

    /**
     * @return void
     */
    public function test_activate_requires_auth()
    {
        $city = City::factory()->create();
        $target = User::factory()->create();

        $response = $this->postJson(route('api.people.activate', ['user' => $target->id, 'city' => $city->id]));
        $response->assertUnauthorized();
    }

    /** Die Aktivierung erfordert eine verwaltete Gemeinde, nicht nur die allgemeine Benutzerberechtigung. */
    public function test_activate_requires_city_administration_or_admin_role(): void
    {
        Permission::findOrCreate('benutzer-bearbeiten', 'web');
        $city = City::factory()->create();
        $otherCity = City::factory()->create();
        $cityAdmin = User::factory()->create();
        $cityAdmin->givePermissionTo('benutzer-bearbeiten');
        $cityAdmin->cities()->attach($city->id, ['permission' => 'a']);
        $admin = User::factory()->create();
        $admin->givePermissionTo('benutzer-bearbeiten');
        $admin->assignRole(RoleService::ROLE_ADMIN);
        $target = User::factory()->create();

        $this->actingAs($cityAdmin, 'api')
            ->postJson(route('api.people.activate', ['user' => $target->id, 'city' => $otherCity->id]))
            ->assertForbidden();
        $this->postJson(route('api.people.activate', ['user' => $target->id, 'city' => $city->id]))
            ->assertOk();

        $otherTarget = User::factory()->create();
        $this->actingAs($admin, 'api')
            ->postJson(route('api.people.activate', ['user' => $otherTarget->id, 'city' => $otherCity->id]))
            ->assertOk();
    }
}
