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
        $actor = User::factory()->createOne();
        $absence = Absence::factory()->createOne(['workflow_status' => Absence::STATUS_NEW]);
        $service = app(AbsenceTransitionService::class);

        $checked = $service->transition($absence, AbsenceState::CHECKED, $actor, 'Geprüft');
        self::assertSame(Absence::STATUS_CHECKED, $checked->workflow_status);
        self::assertSame($actor->id, $checked->admin_id);
        self::assertNotNull($checked->checked_at);

        $again = $service->transition($checked, AbsenceState::CHECKED, $actor);
        self::assertSame($checked->id, $again->id);

        $approved = $service->transition($again, AbsenceState::APPROVED, $actor, 'Freigegeben');
        self::assertSame(Absence::STATUS_APPROVED, $approved->workflow_status);
        self::assertSame($actor->id, $approved->approver_id);
        self::assertNotNull($approved->approved_at);

        $history = app(DomainHistoryService::class)->forSubject('absence', $absence->id);
        self::assertCount(2, $history);
        $first = $history[0] ?? null;
        $second = $history[1] ?? null;
        self::assertNotNull($first);
        self::assertNotNull($second);
        self::assertSame('Geprüft', $first->new_state);
        self::assertSame('Geprüft', $first->reason);
        self::assertSame('Freigegeben', $second->reason);
    }

    public function test_invalid_transition_is_rejected(): void
    {
        $actor = User::factory()->createOne();
        $absence = Absence::factory()->createOne(['workflow_status' => Absence::STATUS_APPROVED]);

        $this->expectException(InvalidArgumentException::class);
        app(AbsenceTransitionService::class)->transition($absence, AbsenceState::CHECKED, $actor);
    }
}
