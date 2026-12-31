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

namespace App\Observers;

use App\Audit\DomainHistoryService;
use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Workflows\AbsenceState;
use Illuminate\Support\Facades\Auth;

/**
 * Hält fachliche Statuswechsel von Abwesenheiten in der Historie fest.
 */
class AbsenceWorkflowHistoryObserver
{
    /**
     * Erzeugt den Observer mit dem Historiendienst.
     */
    public function __construct(private readonly DomainHistoryService $history) {}

    /**
     * Protokolliert einen geänderten Workflow-Status.
     */
    public function updated(Absence $absence): void
    {
        if ($absence->shouldSuppressWorkflowHistory() || ! $absence->wasChanged('workflow_status')) {
            return;
        }
        $previous = AbsenceState::fromLegacy($absence->getOriginal('workflow_status'));
        $current = AbsenceState::fromLegacy($absence->workflow_status);
        $actor = Auth::user();
        $key = $absence->getKey();
        if (! is_int($key) && ! is_string($key)) {
            return;
        }
        $this->history->record(
            'absence',
            $key,
            $actor instanceof User ? $actor : null,
            'workflow_status_changed',
            $previous?->label(),
            $current?->label(),
            null,
            [
                'previous_status' => $previous?->value,
                'new_status' => $current?->value,
            ],
        );
    }
}
