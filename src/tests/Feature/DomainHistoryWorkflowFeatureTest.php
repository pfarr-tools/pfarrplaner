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
use App\Models\People\User;
use App\Workflows\AbsenceState;
use App\Workflows\OfferingSettlementState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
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
}
