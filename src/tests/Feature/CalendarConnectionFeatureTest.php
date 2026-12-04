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

namespace Tests\Feature;

use App\Models\Calendar\External\CalendarConnection;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CalendarConnectionFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** The profile's expected create, store, edit, update and destroy routes are registered. */
    public function test_calendar_connection_routes_are_registered(): void
    {
        foreach ([
            'calendarConnection.create',
            'calendarConnection.store',
            'calendarConnection.edit',
            'calendarConnection.update',
            'calendarConnection.destroy',
        ] as $routeName) {
            $this->assertTrue(Route::has($routeName), "Missing route {$routeName}");
        }
    }

    /** A user can open the blank setup form and see only their own city grants. */
    public function test_user_can_open_calendar_connection_create_form(): void
    {
        $user = User::factory()->create();
        $city = City::factory()->create(['name' => 'Eigene Gemeinde']);
        $otherCity = City::factory()->create(['name' => 'Andere Gemeinde']);
        $user->cities()->attach($city->id, ['permission' => 'r']);

        $this->actingAs($user)
            ->get(route('calendarConnection.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('CalendarConnections/Setup')
                ->where('calendarConnection.title', '')
                ->has('cities', 1)
                ->where('cities.0.id', $city->id)
                ->where('cities.0.name', 'Eigene Gemeinde')
            );

        $this->assertDatabaseMissing('calendar_connection_city', ['city_id' => $otherCity->id]);
    }

    /** A user can edit their own connection and sees its saved city selection. */
    public function test_user_can_open_own_calendar_connection_edit_form(): void
    {
        $user = User::factory()->create();
        $city = City::factory()->create(['name' => 'Kalendergemeinde']);
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $connection = CalendarConnection::factory()->create([
            'user_id' => $user->id,
            'title' => 'Bestehender Kalender',
        ]);
        $connection->cities()->attach($city->id, ['connection_type' => 2]);

        $this->actingAs($user)
            ->get(route('calendarConnection.edit', $connection))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('CalendarConnections/Setup')
                ->where('calendarConnection.id', $connection->id)
                ->where('calendarConnection.title', 'Bestehender Kalender')
                ->where('calendarConnection.cities.0.id', $city->id)
                ->where('calendarConnection.cities.0.pivot.connection_type', 2)
            );
    }

    /** Creating a connection persists its options and only the selected authorized cities. */
    public function test_user_can_create_calendar_connection_for_authorized_cities(): void
    {
        $user = User::factory()->create();
        $city = City::factory()->create();
        $otherCity = City::factory()->create();
        $user->cities()->attach($city->id, ['permission' => 'w']);

        $this->actingAs($user)
            ->post(route('calendarConnection.store'), [
                'title' => 'Mein Kalender',
                'include_vacations' => 1,
                'include_hidden' => true,
                'include_alternate' => false,
                'include_rite_anniversaries' => true,
                'cities' => [
                    $city->id => ['connection_type' => 2],
                ],
            ])
            ->assertRedirect(route('user.profile', ['tab' => 'calendarConnections']));

        $connection = CalendarConnection::query()->where('user_id', $user->id)->sole();
        $this->assertSame('Mein Kalender', $connection->title);
        $this->assertSame(1, (int) $connection->include_vacations);
        $this->assertTrue((bool) $connection->include_hidden);
        $this->assertSame(2, $connection->cities()->whereKey($city->id)->firstOrFail()->pivot->connection_type);
        $this->assertDatabaseMissing('calendar_connection_city', [
            'calendar_connection_id' => $connection->id,
            'city_id' => $otherCity->id,
        ]);
    }

    /** Updating a connection changes its fields and replaces its selected city mappings. */
    public function test_user_can_update_own_calendar_connection(): void
    {
        $user = User::factory()->create();
        $oldCity = City::factory()->create();
        $newCity = City::factory()->create();
        $user->cities()->attach([
            $oldCity->id => ['permission' => 'r'],
            $newCity->id => ['permission' => 'w'],
        ]);
        $connection = CalendarConnection::factory()->create([
            'user_id' => $user->id,
            'title' => 'Alter Titel',
        ]);
        $connection->cities()->attach($oldCity->id, ['connection_type' => 1]);

        $this->actingAs($user)
            ->patch(route('calendarConnection.update', $connection), [
                'title' => 'Neuer Titel',
                'include_vacations' => 0,
                'include_hidden' => false,
                'include_alternate' => true,
                'include_rite_anniversaries' => false,
                'cities' => [
                    $newCity->id => ['connection_type' => 1],
                ],
            ])
            ->assertRedirect(route('user.profile', ['tab' => 'calendarConnections']));

        $this->assertDatabaseHas('calendar_connections', [
            'id' => $connection->id,
            'title' => 'Neuer Titel',
            'include_alternate' => 1,
        ]);
        $this->assertDatabaseMissing('calendar_connection_city', [
            'calendar_connection_id' => $connection->id,
            'city_id' => $oldCity->id,
        ]);
        $this->assertDatabaseHas('calendar_connection_city', [
            'calendar_connection_id' => $connection->id,
            'city_id' => $newCity->id,
            'connection_type' => 1,
        ]);
    }

    /** A user may not view, update or delete another user's calendar connection. */
    public function test_user_cannot_manage_another_users_calendar_connection(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $connection = CalendarConnection::factory()->create([
            'user_id' => $owner->id,
            'title' => 'Privater Kalender',
        ]);

        $this->actingAs($otherUser)
            ->get(route('calendarConnection.edit', $connection))
            ->assertForbidden();
        $this->patch(route('calendarConnection.update', $connection), [
            'title' => 'Übernommen',
            'cities' => [],
        ])->assertForbidden();
        $this->delete(route('calendarConnection.destroy', $connection))->assertForbidden();

        $this->assertDatabaseHas('calendar_connections', [
            'id' => $connection->id,
            'user_id' => $owner->id,
            'title' => 'Privater Kalender',
        ]);
    }

    /** A user cannot include a city they do not have in their own city list. */
    public function test_user_cannot_add_an_unauthorized_city_to_a_calendar_connection(): void
    {
        $user = User::factory()->create();
        $otherCity = City::factory()->create();

        $this->actingAs($user)
            ->from(route('calendarConnection.create'))
            ->post(route('calendarConnection.store'), [
                'title' => 'Unzulässiger Kalender',
                'cities' => [
                    $otherCity->id => ['connection_type' => 2],
                ],
            ])
            ->assertSessionHasErrors("cities.{$otherCity->id}");

        $this->assertDatabaseMissing('calendar_connections', ['title' => 'Unzulässiger Kalender']);
    }

    /** Deleting a connection removes its pivot rows and returns to the profile. */
    public function test_user_can_delete_own_calendar_connection(): void
    {
        $user = User::factory()->create();
        $city = City::factory()->create();
        $connection = CalendarConnection::factory()->create([
            'user_id' => $user->id,
            'title' => 'Zu löschen',
        ]);
        $connection->cities()->attach($city->id, ['connection_type' => 1]);

        $this->actingAs($user)
            ->delete(route('calendarConnection.destroy', $connection))
            ->assertRedirect(route('user.profile', ['tab' => 'calendarConnections']));

        $this->assertDatabaseMissing('calendar_connections', ['id' => $connection->id]);
        $this->assertDatabaseMissing('calendar_connection_city', [
            'calendar_connection_id' => $connection->id,
        ]);
    }
}
