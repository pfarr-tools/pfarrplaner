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

use App\Models\People\Team;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PeopleSelectApiFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return void
     */
    public function test_select_returns_users_with_name_field()
    {
        $city = City::factory()->create();
        $requester = User::factory()->create();
        $requester->cities()->attach($city->id);

        $other = User::factory()->create(['first_name' => 'Anna', 'last_name' => 'Müller']);
        $other->cityScopes()->attach($city->id);

        $response = $this->actingAs($requester, 'api')
            ->getJson(route('api.people.select'));

        $response->assertOk();
        /** @var list<array{id: int, name: string}> $users */
        $users = $response->json('users');
        $this->assertNotEmpty($users);

        /** @var array{id: int, name: string}|null $found */
        $found = collect($users)->firstWhere('id', $other->id);
        $this->assertNotNull($found, 'Other user not found in response');
        $this->assertArrayHasKey('name', $found);
        $this->assertSame('Anna Müller', $found['name']);
    }

    /**
     * @return void
     */
    public function test_select_name_field_uses_name_service_first_last_format()
    {
        $city = City::factory()->create();
        $requester = User::factory()->create();
        $requester->cities()->attach($city->id);

        $other = User::factory()->create(['first_name' => 'Karl', 'last_name' => 'Schmidt', 'title' => 'Pfr.']);
        $other->cityScopes()->attach($city->id);

        $response = $this->actingAs($requester, 'api')
            ->getJson(route('api.people.select'));

        $response->assertOk();
        /** @var list<array{id: int, name: string}> $users */
        $users = $response->json('users');
        /** @var array{id: int, name: string}|null $found */
        $found = collect($users)->firstWhere('id', $other->id);
        $this->assertNotNull($found);
        // FIRST_LAST format does not include title — title belongs to TITLE_FIRST_LAST
        $this->assertSame('Karl Schmidt', $found['name']);
    }

    /**
     * @return void
     */
    public function test_select_only_returns_users_visible_to_requester()
    {
        $city = City::factory()->create();
        $otherCity = City::factory()->create();

        $requester = User::factory()->create();
        $requester->cities()->attach($city->id);

        $visible = User::factory()->create(['first_name' => 'Sichtbar', 'last_name' => 'Person']);
        $visible->cityScopes()->attach($city->id);

        $hidden = User::factory()->create(['first_name' => 'Versteckt', 'last_name' => 'Person']);
        $hidden->cityScopes()->attach($otherCity->id);

        $response = $this->actingAs($requester, 'api')
            ->getJson(route('api.people.select'));

        $response->assertOk();
        /** @var list<array{id: int}> $users */
        $users = $response->json('users');
        $ids = collect($users)->pluck('id');
        $this->assertTrue($ids->contains($visible->id));
        $this->assertFalse($ids->contains($hidden->id));
    }

    /**
     * Die Auswahlantwort enthält Personen und Teams mit Namen für den Editor.
     *
     * @return void
     */
    public function test_select_returns_users_and_teams_for_the_participants_editor()
    {
        $city = City::factory()->create();
        $requester = User::factory()->create();
        $requester->cities()->attach($city->id);
        $member = User::factory()->create(['first_name' => 'Anna', 'last_name' => 'Müller']);
        $member->cityScopes()->attach($city->id);
        $team = Team::factory()->create(['name' => 'Team Muster', 'city_id' => $city->id]);
        $team->users()->attach($member->id);

        $response = $this->actingAs($requester, 'api')
            ->getJson(route('api.people.select'));

        $response->assertOk()
            ->assertJsonStructure([
                'users' => [['id', 'name']],
                'teams' => [['id', 'name', 'users' => [['id', 'name']]]],
            ]);
        $this->assertSame('Team Muster', $response->json('teams.0.name'));
    }

    /**
     * Die Auswahlantwort erfordert eine Anmeldung.
     *
     * @return void
     */
    public function test_select_requires_authentication()
    {
        $this->getJson(route('api.people.select'))->assertUnauthorized();
    }

    /**
     * @return void
     */
    public function test_email_lookup_returns_visible_person_with_matching_email()
    {
        $city = City::factory()->create();
        $requester = User::factory()->create();
        $requester->cities()->attach($city->id);

        $visible = User::factory()->create(['email' => 'anna@example.test']);
        $visible->cityScopes()->attach(City::factory()->create()->id);
        $alreadyAvailable = User::factory()->create(['email' => 'already@example.test']);
        $alreadyAvailable->cityScopes()->attach($city->id);

        $response = $this->actingAs($requester, 'api')
            ->postJson(route('api.people.email'), ['email' => 'ANNA@EXAMPLE.TEST']);

        $response->assertOk()
            ->assertJsonPath('person.id', $visible->id)
            ->assertJsonPath('person.email', 'anna@example.test');

        $this->actingAs($requester, 'api')
            ->postJson(route('api.people.email'), ['email' => 'already@example.test'])
            ->assertOk()
            ->assertJsonPath('person.id', $alreadyAvailable->id)
            ->assertJsonPath('person.email', 'already@example.test');
    }
}
