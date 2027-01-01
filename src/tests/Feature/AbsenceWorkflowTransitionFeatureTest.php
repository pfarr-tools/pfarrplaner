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
use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Workflows\AbsenceState;
use App\Workflows\AbsenceTransitionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Prüft zentrale Abwesenheitsübergänge, Idempotenz und Historisierung.
 */
class AbsenceWorkflowTransitionFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_transition_sets_metadata_history_and_is_idempotent(): void
    {
        $owner = User::factory()->createOne();
        $admin = User::factory()->createOne();
        $approver = User::factory()->createOne();
        $owner->vacationAdmins()->attach($admin->id, ['relation' => 'vacation_admin']);
        $owner->vacationApprovers()->attach($approver->id, ['relation' => 'vacation_approver']);
        $absence = Absence::factory()->createOne([
            'user_id' => $owner->id,
            'workflow_status' => Absence::STATUS_NEW,
        ]);
        $service = app(AbsenceTransitionService::class);

        $checked = $service->transition($absence, AbsenceState::CHECKED, $admin, 'Geprüft');
        self::assertSame(Absence::STATUS_CHECKED, $checked->workflow_status);
        self::assertSame($admin->id, $checked->admin_id);
        self::assertNotNull($checked->checked_at);

        $again = $service->transition($checked, AbsenceState::CHECKED, $admin);
        self::assertSame($checked->id, $again->id);
        $approved = $service->transition($again, AbsenceState::APPROVED, $approver, 'Freigegeben');
        self::assertSame(Absence::STATUS_APPROVED, $approved->workflow_status);
        self::assertSame($approver->id, $approved->approver_id);
        self::assertNotNull($approved->approved_at);

        $history = app(DomainHistoryService::class)->forSubject('absence', $absence->id);
        self::assertCount(2, $history);
        $first = $history[0] ?? null;
        $second = $history[1] ?? null;
        self::assertNotNull($first);
        self::assertNotNull($second);
        self::assertSame($admin->id, $first->actor_id);
        self::assertSame('Geprüft', $first->new_state);
        self::assertSame('Geprüft', $first->reason);
        self::assertSame($approver->id, $second->actor_id);
        self::assertSame('Freigegeben', $second->reason);
    }

    public function test_invalid_transition_is_rejected(): void
    {
        $owner = User::factory()->createOne();
        $admin = User::factory()->createOne();
        $owner->vacationAdmins()->attach($admin->id, ['relation' => 'vacation_admin']);
        $absence = Absence::factory()->createOne([
            'user_id' => $owner->id,
            'workflow_status' => Absence::STATUS_APPROVED,
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(AbsenceTransitionService::class)->transition($absence, AbsenceState::CHECKED, $admin);
    }

    public function test_unauthorized_actor_cannot_trigger_workflow_transition(): void
    {
        $owner = User::factory()->createOne();
        $approver = User::factory()->createOne();
        $owner->vacationApprovers()->attach($approver->id, ['relation' => 'vacation_approver']);
        $absence = Absence::factory()->createOne([
            'user_id' => $owner->id,
            'workflow_status' => Absence::STATUS_NEW,
        ]);

        $this->expectException(AuthorizationException::class);
        app(AbsenceTransitionService::class)->transition($absence, AbsenceState::CHECKED, $owner);
    }

    public function test_approver_needs_started_workflow_and_self_administered_can_self_approve(): void
    {
        $owner = User::factory()->createOne();
        $approver = User::factory()->createOne();
        $owner->vacationApprovers()->attach($approver->id, ['relation' => 'vacation_approver']);
        $absence = Absence::factory()->createOne([
            'user_id' => $owner->id,
            'workflow_status' => Absence::STATUS_NEW,
        ]);
        try {
            app(AbsenceTransitionService::class)->transition($absence, AbsenceState::APPROVED, $approver);
            self::fail('Genehmigung ohne laufenden Workflow wurde nicht abgelehnt.');
        } catch (AuthorizationException) {
            self::assertSame(Absence::STATUS_NEW, $absence->fresh()?->workflow_status);
        }

        $selfOwner = User::factory()->createOne();
        $selfAbsence = Absence::factory()->createOne([
            'user_id' => $selfOwner->id,
            'workflow_status' => Absence::STATUS_NEW,
        ]);
        $approved = app(AbsenceTransitionService::class)->transition(
            $selfAbsence,
            AbsenceState::SELF_ADMINISTERED_AND_APPROVED,
            $selfOwner,
            'Ohne Workflow selbst erledigt',
        );
        self::assertSame(Absence::STATUS_SELF_ADMINISTERED_AND_APPROVED, $approved->workflow_status);
        self::assertCount(1, app(DomainHistoryService::class)->forSubject('absence', $selfAbsence->id));
    }
}
