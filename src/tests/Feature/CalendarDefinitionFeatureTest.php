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

use App\Models\Calendar\CalendarDefinition;
use App\Models\Calendar\External\CalendarConnection;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Prüft entkoppelte Kalenderdefinitionen, stabile URIs und Eigentümerrechte.
 */
class CalendarDefinitionFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_connection_creation_migrates_filters_into_reusable_definition(): void
    {
        $user = User::factory()->createOne();
        $city = City::factory()->createOne();
        $user->cities()->attach($city->id, ['permission' => 'w']);

        $this->actingAs($user)
            ->post(route('calendarConnection.store'), [
                'title' => 'Mein Kalender',
                'include_vacations' => 1,
                'include_hidden' => true,
                'include_alternate' => true,
                'include_rite_anniversaries' => true,
                'cities' => [$city->id => ['connection_type' => 2]],
            ])
            ->assertRedirect(route('user.profile', ['tab' => 'calendarConnections']));

        $connection = CalendarConnection::query()->where('user_id', $user->id)->sole();
        $definition = $connection->definition;
        self::assertInstanceOf(CalendarDefinition::class, $definition);
        self::assertSame('Mein Kalender', $definition->title);
        self::assertSame('mein-kalender', $definition->slug);
        self::assertSame($user->id, $definition->owner_id);
        self::assertTrue($definition->flag('include_hidden'));
        self::assertTrue($definition->flag('include_alternate'));
        self::assertTrue($definition->flag('include_vacations'));
        self::assertTrue($definition->flag('include_rite_anniversaries'));
        self::assertSame(2, $definition->connectionTypeForCity($city->id));
        self::assertTrue($connection->filterFlag('include_hidden'));
        self::assertSame(2, $connection->connectionTypeForCity($connection->cities()->firstOrFail()));
    }

    public function test_title_change_keeps_stable_resource_identity_and_uri(): void
    {
        $user = User::factory()->createOne();
        $city = City::factory()->createOne();
        $user->cities()->attach($city->id, ['permission' => 'w']);

        $this->actingAs($user)->post(route('calendarConnection.store'), [
            'title' => 'Stabiler Titel',
            'cities' => [$city->id => ['connection_type' => 1]],
        ]);
        $connection = CalendarConnection::query()->where('user_id', $user->id)->sole();
        $definition = $connection->definition;
        self::assertInstanceOf(CalendarDefinition::class, $definition);
        $originalSlug = $definition->slug;
        $originalUuid = $definition->uuid;
        $originalUri = $connection->uri;

        $this->actingAs($user)->patch(route('calendarConnection.update', $connection), [
            'title' => 'Geänderter Titel',
            'cities' => [$city->id => ['connection_type' => 2]],
        ]);

        $connection->refresh();
        $definition->refresh();
        self::assertSame($originalSlug, $definition->slug);
        self::assertSame($originalUuid, $definition->uuid);
        self::assertSame($originalUri, $connection->uri);
        self::assertSame('Geänderter Titel', $definition->title);
        self::assertSame(2, $definition->connectionTypeForCity($city->id));
    }

    public function test_definition_is_protected_by_owner_policy_and_unique_slug_per_owner(): void
    {
        $owner = User::factory()->createOne();
        $other = User::factory()->createOne();
        $first = CalendarDefinition::query()->create([
            'owner_id' => $owner->id,
            'title' => 'Sommerkalender',
            'filters' => [],
        ]);
        $second = CalendarDefinition::query()->create([
            'owner_id' => $owner->id,
            'title' => 'Sommerkalender',
            'filters' => [],
        ]);

        self::assertSame('sommerkalender', $first->slug);
        self::assertSame('sommerkalender-2', $second->slug);
        self::assertTrue(Gate::forUser($owner)->allows('view', $first));
        self::assertFalse(Gate::forUser($other)->allows('view', $first));
        self::assertFalse(Gate::forUser($other)->allows('update', $first));
        self::assertFalse(Gate::forUser($other)->allows('delete', $first));
    }
}
