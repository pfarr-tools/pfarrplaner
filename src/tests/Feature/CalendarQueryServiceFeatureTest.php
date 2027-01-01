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
use App\Calendar\Enums\CalendarEntryStatus;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Services\CalendarAccessService;
use App\Calendar\Services\CalendarPresentationService;
use App\Calendar\Services\CalendarQueryService;
use App\Models\Calendar\CalendarEntry;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
use App\Services\RoleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft Autorisierung, Filter, Grenzfälle und Darstellung der Kalenderabfrage.
 */
class CalendarQueryServiceFeatureTest extends TestCase
{
    use RefreshDatabase;

    private City $cityA;

    private City $cityB;

    private User $userA;

    private User $userB;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cityA = City::factory()->createOne();
        $this->cityB = City::factory()->createOne();
        $this->userA = User::factory()->createOne();
        $this->userA->cities()->attach($this->cityA->id, ['permission' => 'r']);
        $this->userB = User::factory()->createOne();
        $this->userB->cities()->attach($this->cityB->id, ['permission' => 'r']);
        $this->admin = User::factory()->createOne();
        $this->admin->assignRole(RoleService::ROLE_ADMIN);
    }

    public function test_access_control_limits_visibility_for_guests_users_participants_and_admins(): void
    {
        $public = $this->createEntry('public', CalendarEntryVisibility::PUBLIC, [$this->cityA->id]);
        $internalA = $this->createEntry('internal-a', CalendarEntryVisibility::INTERNAL, [$this->cityA->id]);
        $this->createEntry('internal-b', CalendarEntryVisibility::INTERNAL, [$this->cityB->id]);
        $private = $this->createEntry('private-a', CalendarEntryVisibility::PRIVATE, [$this->cityA->id], $this->userA);
        $confidential = $this->createEntry('confidential-a', CalendarEntryVisibility::CONFIDENTIAL, [$this->cityA->id], $this->userA);

        $queryService = app(CalendarQueryService::class);
        $access = app(CalendarAccessService::class);
        $query = CalendarQuery::forRange(
            CarbonImmutable::parse('2026-01-01 00:00', 'Europe/Berlin'),
            CarbonImmutable::parse('2026-12-31 23:59', 'Europe/Berlin'),
        );

        $guest = $queryService->query($query, $access->forUser(null));
        self::assertSame([$public->uuid], $guest->pluck('uuid')->all());

        $ownUser = $queryService->query($query, $access->forUser($this->userA));
        self::assertCount(4, $ownUser);
        self::assertTrue($ownUser->contains('uuid', $internalA->uuid));
        self::assertTrue($ownUser->contains('uuid', $private->uuid));
        self::assertTrue($ownUser->contains('uuid', $confidential->uuid));

        $foreignUser = $queryService->query($query, $access->forUser($this->userB));
        self::assertCount(2, $foreignUser);
        self::assertFalse($foreignUser->contains('uuid', $private->uuid));

        $admin = $queryService->query($query, $access->forUser($this->admin));
        self::assertCount(5, $admin);
    }

    public function test_direct_uid_lookup_enforces_the_same_access_rules(): void
    {
        $private = $this->createEntry('private-a', CalendarEntryVisibility::PRIVATE, [$this->cityA->id], $this->userA);
        $queryService = app(CalendarQueryService::class);
        $access = app(CalendarAccessService::class);

        self::assertNull($queryService->findByUid($private->uuid, $access->forUser(null)));
        self::assertNull($queryService->findByUid($private->uuid, $access->forUser($this->userB)));
        self::assertNotNull($queryService->findByUid($private->uuid, $access->forUser($this->userA)));
        self::assertNotNull($queryService->findByUid($private->uuid, $access->forUser($this->admin)));
    }

    public function test_filters_narrow_results_but_never_widen_access(): void
    {
        $this->createEntry('a', CalendarEntryVisibility::PUBLIC, [$this->cityA->id]);
        $this->createEntry('b', CalendarEntryVisibility::PUBLIC, [$this->cityB->id]);
        $this->createEntry('c', CalendarEntryVisibility::PRIVATE, [$this->cityB->id]);

        $queryService = app(CalendarQueryService::class);
        $access = app(CalendarAccessService::class);
        $query = new CalendarQuery(
            start: CarbonImmutable::parse('2026-01-01 00:00', 'Europe/Berlin'),
            end: CarbonImmutable::parse('2026-12-31 23:59', 'Europe/Berlin'),
            types: ['service'],
            cityIds: [$this->cityB->id],
            statuses: [CalendarEntryStatus::CONFIRMED],
            busy: true,
        );

        $result = $queryService->query($query, $access->forUser(null));
        self::assertCount(1, $result);
        self::assertSame('b', $result->first()?->title);
    }

    public function test_overlap_boundaries_exclude_touching_intervals_and_handle_dst(): void
    {
        $this->createEntry('touch-start', CalendarEntryVisibility::PUBLIC, [], null, '2026-03-29 08:00:00', '2026-03-29 09:00:00');
        $this->createEntry('inside', CalendarEntryVisibility::PUBLIC, [], null, '2026-03-29 09:00:00', '2026-03-29 10:00:00');
        $this->createEntry('touch-end', CalendarEntryVisibility::PUBLIC, [], null, '2026-03-29 10:00:00', '2026-03-29 11:00:00');

        $queryService = app(CalendarQueryService::class);
        $query = CalendarQuery::forRange(
            CarbonImmutable::parse('2026-03-29 09:00', 'Europe/Berlin'),
            CarbonImmutable::parse('2026-03-29 10:00', 'Europe/Berlin'),
        );
        $result = $queryService->query($query, CalendarAccessContext::guest());
        self::assertSame(['inside'], $result->pluck('title')->all());
    }

    public function test_presentation_hides_sensitive_details_from_guests(): void
    {
        $entry = $this->createEntry('a', CalendarEntryVisibility::PUBLIC, [$this->cityA->id], $this->userA);
        $entry->forceFill(['metadata' => ['secret' => 'intern']])->save();
        $access = app(CalendarAccessService::class);
        $presentation = app(CalendarPresentationService::class);

        $guest = $presentation->present($entry->fresh() ?? $entry, $access->forUser(null));
        self::assertArrayNotHasKey('metadata', $guest);
        self::assertArrayNotHasKey('participants', $guest);
        $internal = $presentation->present($entry->fresh() ?? $entry, $access->forUser($this->userA));
        self::assertSame(['secret' => 'intern'], $internal['metadata'] ?? null);
        self::assertNotEmpty($internal['participants'] ?? []);
    }

    public function test_location_source_and_recurrence_master_filters_keep_access_rules(): void
    {
        $locationA = Location::factory()->createOne();
        $locationB = Location::factory()->createOne();
        $earlier = CarbonImmutable::parse('2025-01-05 10:00', 'Europe/Berlin')->utc();
        $entry = $this->createEntry('Serie', CalendarEntryVisibility::PUBLIC, [$this->cityA->id]);
        $entry->forceFill([
            'source_id' => 'series-1',
            'starts_at' => $earlier,
            'ends_at' => $earlier->addHour(),
            'metadata' => ['rrule' => 'FREQ=WEEKLY'],
        ])->save();
        $entry->locations()->sync([$locationA->id]);

        $otherStart = CarbonImmutable::parse('2025-01-06 10:00', 'Europe/Berlin')->utc();
        $other = $this->createEntry('Andere', CalendarEntryVisibility::PUBLIC, [$this->cityA->id]);
        $other->forceFill([
            'source_id' => 'series-2',
            'starts_at' => $otherStart,
            'ends_at' => $otherStart->addHour(),
            'metadata' => ['rrule' => 'FREQ=WEEKLY'],
        ])->save();
        $other->locations()->sync([$locationB->id]);

        $queryService = app(CalendarQueryService::class);
        $range = CalendarQuery::forRange(
            CarbonImmutable::parse('2026-01-01 00:00', 'Europe/Berlin'),
            CarbonImmutable::parse('2026-12-31 23:59', 'Europe/Berlin'),
        );
        self::assertSame([], $queryService->query($range, CalendarAccessContext::guest())->pluck('title')->all());

        $recurring = $queryService->query(
            $range->withIncludeRecurring(),
            CalendarAccessContext::guest(),
        );
        self::assertSame(['Serie', 'Andere'], $recurring->pluck('title')->all());

        self::assertSame(
            ['Serie'],
            $queryService->query(
                $range->withIncludeRecurring()->withLocationIds([$locationA->id]),
                CalendarAccessContext::guest(),
            )->pluck('title')->all(),
        );
        $bySource = new CalendarQuery(
            start: $range->start,
            end: $range->end,
            sourceTypes: ['service'],
            sourceIds: ['series-2'],
            includeRecurring: true,
        );
        self::assertSame(['Andere'], $queryService->query($bySource, CalendarAccessContext::guest())->pluck('title')->all());
    }

    public function test_explicitly_viewable_absence_owners_are_authorized_without_widening_other_entries(): void
    {
        $absence = $this->createEntry('Abwesenheit', CalendarEntryVisibility::PRIVATE, [], null);
        $absence->forceFill([
            'source_type' => 'absence',
            'metadata' => ['user_id' => $this->userB->id],
        ])->save();
        $absence->users()->attach($this->userB->id, ['role' => 'absent']);
        $queryService = app(CalendarQueryService::class);
        $access = app(CalendarAccessService::class);
        $range = CalendarQuery::forRange(
            CarbonImmutable::parse('2026-01-01 00:00', 'Europe/Berlin'),
            CarbonImmutable::parse('2026-12-31 23:59', 'Europe/Berlin'),
        );
        $query = new CalendarQuery(
            start: $range->start,
            end: $range->end,
            sourceTypes: ['absence'],
            userIds: [$this->userB->id],
        );

        self::assertCount(0, $queryService->query($query, $access->forUser($this->userA)));
        self::assertCount(1, $queryService->query(
            $query,
            $access->forUser($this->userA, [$this->userB->id]),
        ));
        self::assertNull($queryService->findByUid(
            $absence->uuid,
            $access->forUser($this->userA),
        ));
        self::assertNotNull($queryService->findByUid(
            $absence->uuid,
            $access->forUser($this->userA, [$this->userB->id]),
        ));
    }

    /**
     * @param  list<int|string>  $cityIds
     */
    private function createEntry(
        string $title,
        CalendarEntryVisibility $visibility,
        array $cityIds,
        ?User $participant = null,
        string $start = '2026-06-01 10:00:00',
        string $end = '2026-06-01 11:00:00',
    ): CalendarEntry {
        $entry = new CalendarEntry;
        $entry->fill([
            'source_type' => 'service',
            'source_id' => $title,
            'source_key' => '',
            'type' => 'service',
            'title' => $title,
            'starts_at' => CarbonImmutable::parse($start, 'Europe/Berlin')->utc(),
            'ends_at' => CarbonImmutable::parse($end, 'Europe/Berlin')->utc(),
            'visibility' => $visibility,
            'content_hash' => hash('sha256', $title.$visibility->value),
        ]);
        $entry->save();
        $entry->cities()->sync($cityIds);
        if ($participant !== null) {
            $entry->users()->attach($participant->id, ['role' => 'participant']);
        }

        return $entry;
    }
}
