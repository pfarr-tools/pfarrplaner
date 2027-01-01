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

use App\Audit\DomainHistoryService;
use App\Models\DomainHistoryEntry;
use App\Models\Leave\Absence;
use App\Models\OfferingSettlement;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\RoleService;
use App\Workflows\AbsenceState;
use App\Workflows\OfferingSettlementState;
use App\Workflows\OfferingSettlementTransitionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Prüft fachliche Historie, Unveränderlichkeit und Abwesenheitsstatus-Übergänge.
 */
class DomainHistoryWorkflowFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_is_immutable_and_scoped_by_subject(): void
    {
        $actor = User::factory()->createOne();
        $service = app(DomainHistoryService::class);
        $entry = $service->record(
            'absence',
            42,
            $actor,
            'approved',
            'Geprüft',
            'Genehmigt',
            'Vertretung geklärt',
            ['source' => 'test'],
        );
        $service->record('absence', 43, null, 'checked');

        $entries = $service->forSubject('absence', 42);
        self::assertCount(1, $entries);
        $first = $entries->first();
        self::assertNotNull($first);
        self::assertSame('Genehmigt', $first->new_state);
        self::assertSame('Vertretung geklärt', $first->reason);
        self::assertSame(['source' => 'test'], $first->context);

        $rejected = false;
        try {
            $entry->update(['decision' => 'changed']);
        } catch (\LogicException) {
            $rejected = true;
        }
        self::assertTrue($rejected);

        DB::table('domain_history_entries')->where('id', $entry->id)->update(['occurred_at' => now()->subDays(200)]);
        self::assertSame(1, $service->prune(90));
        self::assertNull(DomainHistoryEntry::query()->find($entry->id));
    }

    public function test_domain_history_prune_command_removes_old_entries(): void
    {
        $service = app(DomainHistoryService::class);
        $entry = $service->record('absence', 7, null, 'checked');
        DB::table('domain_history_entries')->where('id', $entry->id)->update(['occurred_at' => now()->subDays(120)]);
        self::assertSame(0, Artisan::call('history:prune', ['--days' => 90]));
        self::assertNull(DomainHistoryEntry::query()->find($entry->id));
    }

    public function test_offering_settlement_state_enum_matches_legacy_values(): void
    {
        self::assertSame(OfferingSettlementState::PENDING, OfferingSettlementState::fromLegacy('pending'));
        self::assertSame(OfferingSettlementState::FINALIZED, OfferingSettlementState::fromLegacy('finalized'));
        self::assertNull(OfferingSettlementState::fromLegacy('unknown'));
        self::assertTrue(OfferingSettlementState::PENDING->canTransitionTo(OfferingSettlementState::FINALIZED));
        self::assertFalse(OfferingSettlementState::FINALIZED->canTransitionTo(OfferingSettlementState::PENDING));
        self::assertSame('Abgeschlossen', OfferingSettlementState::FINALIZED->label());
    }

    public function test_absence_state_enum_and_workflow_observer_record_transitions(): void
    {
        self::assertSame(AbsenceState::NEW, AbsenceState::fromLegacy(Absence::STATUS_NEW));
        self::assertNull(AbsenceState::fromLegacy(999));
        self::assertTrue(AbsenceState::NEW->canTransitionTo(AbsenceState::CHECKED));
        self::assertTrue(AbsenceState::CHECKED->canTransitionTo(AbsenceState::APPROVED));
        self::assertFalse(AbsenceState::APPROVED->canTransitionTo(AbsenceState::CHECKED));
        self::assertSame('Genehmigt', AbsenceState::APPROVED->label());

        $actor = User::factory()->createOne();
        $absence = Absence::factory()->createOne(['workflow_status' => Absence::STATUS_NEW]);
        $this->actingAs($actor);
        $absence->update(['workflow_status' => Absence::STATUS_APPROVED]);

        $entries = app(DomainHistoryService::class)->forSubject('absence', $absence->id);
        self::assertCount(1, $entries);
        $entry = $entries->first();
        self::assertNotNull($entry);
        self::assertSame($actor->id, $entry->actor_id);
        self::assertSame('Neu', $entry->previous_state);
        self::assertSame('Genehmigt', $entry->new_state);
    }

    public function test_history_validates_identifiers_and_uses_subject_policy_for_access(): void
    {
        $owner = User::factory()->createOne();
        $foreign = User::factory()->createOne();
        $absence = Absence::factory()->createOne([
            'user_id' => $owner->id,
            'workflow_status' => Absence::STATUS_CHECKED,
        ]);
        $entry = app(DomainHistoryService::class)->record(
            'absence',
            $absence->id,
            $owner,
            'workflow_transition',
            'Geprüft',
            'Genehmigt',
        );

        self::assertTrue(Gate::forUser($owner)->allows('view', $entry));
        self::assertFalse(Gate::forUser($foreign)->allows('view', $entry));
        $superAdmin = User::factory()->createOne();
        $superAdmin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        self::assertTrue(Gate::forUser($superAdmin)->allows('view', $entry));
        self::assertFalse(Gate::forUser($owner)->allows('viewAny', DomainHistoryEntry::class));

        $this->expectException(InvalidArgumentException::class);
        app(DomainHistoryService::class)->record(' ', 1, null, 'decision');
    }

    public function test_history_prune_expired_uses_configured_retention(): void
    {
        config(['audit.domain_history_retention_days' => 5]);
        $service = app(DomainHistoryService::class);
        $old = $service->record('absence', 1, null, 'checked');
        $fresh = $service->record('absence', 2, null, 'checked');
        DB::table('domain_history_entries')->where('id', $old->id)->update(['occurred_at' => now()->subDays(10)]);

        self::assertSame(1, $service->pruneExpired());
        self::assertNull(DomainHistoryEntry::query()->find($old->id));
        self::assertNotNull(DomainHistoryEntry::query()->find($fresh->id));
    }

    public function test_offering_settlement_transition_is_authorized_idempotent_and_historical(): void
    {
        $city = City::factory()->createOne();
        $service = Service::factory()->createOne(['city_id' => $city->id]);
        $settlement = OfferingSettlement::query()->create([
            'service_id' => $service->id,
            'revision' => 1,
            'snapshot' => [],
            'signatures' => [],
            'status' => OfferingSettlementState::PENDING->value,
            'snapshot_hash' => str_repeat('a', 64),
        ]);
        $actor = User::factory()->createOne();
        $actor->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $transitions = app(OfferingSettlementTransitionService::class);

        $finalized = $transitions->transition(
            $settlement,
            OfferingSettlementState::FINALIZED,
            $actor,
            'Abgeschlossen',
            ['source' => 'test'],
        );
        self::assertSame(OfferingSettlementState::FINALIZED->value, $finalized->status);
        self::assertSame($finalized->id, $transitions->transition($finalized, OfferingSettlementState::FINALIZED, $actor)->id);
        $history = app(DomainHistoryService::class)->forSubject('offering_settlement', $settlement->id);
        self::assertCount(1, $history);
        $entry = $history->first();
        self::assertNotNull($entry);
        self::assertSame($actor->id, $entry->actor_id);
        self::assertSame('Abgeschlossen', $entry->new_state);
        self::assertSame(['source' => 'test', 'previous_status' => 'pending', 'new_status' => 'finalized'], $entry->context);
        self::assertTrue(Gate::forUser($actor)->allows('view', $entry));

        $foreign = User::factory()->createOne();
        self::assertFalse(Gate::forUser($foreign)->allows('view', $entry));
        $this->expectException(InvalidArgumentException::class);
        $transitions->transition($finalized, OfferingSettlementState::PENDING, $actor);
    }
}
