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

use App\Calendar\Enums\CalendarEntryVisibility;
use App\Models\Calendar\CalendarEntry;
use App\Models\People\User;
use App\Models\Places\City;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft den zentralen Kalenderabfrage-Endpunkt mit Autorisierung und Feldauswahl.
 */
class CalendarEntryApiFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_entries_endpoint_returns_only_authorized_entries(): void
    {
        $city = City::factory()->createOne();
        $user = User::factory()->createOne();
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $foreign = City::factory()->createOne();
        $public = $this->entry('Öffentlich', CalendarEntryVisibility::PUBLIC, [$city->id]);
        $internal = $this->entry('Intern', CalendarEntryVisibility::INTERNAL, [$city->id]);
        $this->entry('Fremd', CalendarEntryVisibility::INTERNAL, [$foreign->id]);
        $private = $this->entry('Privat', CalendarEntryVisibility::PRIVATE, [$city->id], $user);

        $response = $this->actingAs($user, 'api')->getJson(route('api.calendar.entries', [
            'from' => '2026-06-01',
            'to' => '2026-06-30',
        ]));
        $response->assertOk();
        $data = $response->json('data');
        self::assertIsArray($data);
        $titles = [];
        foreach ($data as $row) {
            if (is_array($row) && isset($row['title']) && is_string($row['title'])) {
                $titles[] = $row['title'];
            }
        }
        self::assertContains('Öffentlich', $titles);
        self::assertContains('Intern', $titles);
        self::assertContains('Privat', $titles);
        self::assertNotContains('Fremd', $titles);
        self::assertCount(3, $titles);
        self::assertNotNull($public->uuid);
        self::assertNotNull($internal->uuid);
        self::assertNotNull($private->uuid);
    }

    public function test_entries_endpoint_requires_authentication_and_limits_range(): void
    {
        $this->getJson(route('api.calendar.entries', ['from' => '2026-06-01', 'to' => '2026-06-30']))
            ->assertUnauthorized();

        $user = User::factory()->createOne();
        $this->actingAs($user, 'api')
            ->getJson(route('api.calendar.entries', ['from' => '2026-01-01', 'to' => '2028-01-01']))
            ->assertStatus(422);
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
