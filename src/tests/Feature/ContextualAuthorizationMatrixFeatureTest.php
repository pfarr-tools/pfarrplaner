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

use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Services\CalendarAccessService;
use App\Calendar\Services\CalendarPresentationService;
use App\Calendar\Services\CalendarQueryService;
use App\Models\Calendar\CalendarDefinition;
use App\Models\Calendar\CalendarEntry;
use App\Models\Calendar\External\CalendarConnection;
use App\Models\People\User;
use App\Models\Places\City;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Prüft die durchgängigen Dimensionen Capability, Scope, Objekt, Feld, Zeit und öffentliche Darstellung.
 */
class ContextualAuthorizationMatrixFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_city_scope_and_participation_are_rechecked_on_every_query(): void
    {
        $city = City::factory()->createOne();
        $user = User::factory()->createOne();
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $entry = $this->entry('Intern', CalendarEntryVisibility::INTERNAL, [$city->id]);
        $private = $this->entry('Privat', CalendarEntryVisibility::PRIVATE, [$city->id], $user);
        $access = app(CalendarAccessService::class);
        $queries = app(CalendarQueryService::class);

        self::assertSame(2, $queries->query($this->range(), $access->forUser($user))->count());

        $user->cities()->detach($city->id);
        $user->unsetRelation('cities');
        self::assertSame(1, $queries->query($this->range(), $access->forUser($user))->count());

        $private->users()->detach($user->id);
        $private->unsetRelation('users');
        self::assertSame(0, $queries->query($this->range(), $access->forUser($user))->count());
        self::assertNotNull($entry->uuid);
    }

    public function test_guest_public_presentation_hides_private_fields(): void
    {
        $entry = $this->entry('Öffentlich', CalendarEntryVisibility::PUBLIC, []);
        $entry->forceFill(['metadata' => ['internal' => 'secret'], 'description' => 'sichtbar'])->save();
        $presentation = app(CalendarPresentationService::class);
        $access = app(CalendarAccessService::class);

        $guest = $presentation->present($entry->fresh() ?? $entry, $access->forUser(null));
        self::assertSame('Öffentlich', $guest['title']);
        self::assertArrayNotHasKey('metadata', $guest);
        self::assertArrayNotHasKey('participants', $guest);

        $user = User::factory()->createOne();
        $authenticated = $presentation->present($entry->fresh() ?? $entry, $access->forUser($user));
        self::assertSame(['internal' => 'secret'], $authenticated['metadata'] ?? null);
    }

    public function test_owner_policies_protect_calendar_configuration_objects(): void
    {
        $owner = User::factory()->createOne();
        $other = User::factory()->createOne();
        $connection = CalendarConnection::factory()->createOne(['user_id' => $owner->id, 'title' => 'Mein Kalender']);
        $definition = CalendarDefinition::query()->create([
            'owner_id' => $owner->id,
            'title' => 'Definition',
            'filters' => [],
        ]);

        self::assertTrue(Gate::forUser($owner)->allows('update', $connection));
        self::assertFalse(Gate::forUser($other)->allows('update', $connection));
        self::assertTrue(Gate::forUser($owner)->allows('view', $definition));
        self::assertFalse(Gate::forUser($other)->allows('view', $definition));
    }

    public function test_web_extranet_and_api_channels_enforce_authentication_separately(): void
    {
        $this->get(route('calendar'))->assertRedirect();
        $this->getJson(route('api.calendar.entries', ['from' => '2026-06-01', 'to' => '2026-06-30']))
            ->assertUnauthorized();
        $this->getJson('/extranet/user/services/next')->assertUnauthorized();
    }

    private function range(): CalendarQuery
    {
        return CalendarQuery::forRange(
            CarbonImmutable::parse('2026-01-01 00:00', 'Europe/Berlin'),
            CarbonImmutable::parse('2026-12-31 23:59', 'Europe/Berlin'),
        );
    }

    /**
     * @param  list<int|string>  $cityIds
     */
    private function entry(string $title, CalendarEntryVisibility $visibility, array $cityIds, ?User $participant = null): CalendarEntry
    {
        $entry = new CalendarEntry;
        $entry->fill([
            'source_type' => 'service',
            'source_id' => $title,
            'source_key' => '',
            'type' => 'service',
            'title' => $title,
            'starts_at' => CarbonImmutable::parse('2026-06-10 10:00', 'Europe/Berlin')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-06-10 11:00', 'Europe/Berlin')->utc(),
            'visibility' => $visibility,
            'content_hash' => hash('sha256', $title),
        ]);
        $entry->save();
        $entry->cities()->sync($cityIds);
        if ($participant !== null) {
            $entry->users()->attach($participant->id, ['role' => 'participant']);
        }

        return $entry;
    }
}
