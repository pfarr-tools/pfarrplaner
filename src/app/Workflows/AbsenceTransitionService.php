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

namespace App\Workflows;

use App\Audit\DomainHistoryService;
use App\Models\Leave\Absence;
use App\Models\People\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Führt autorisierte, idempotente Statusübergänge für Abwesenheiten aus.
 */
class AbsenceTransitionService
{
    /**
     * Erzeugt den Dienst mit der fachlichen Historie.
     */
    public function __construct(private readonly DomainHistoryService $history) {}

    /**
     * Setzt einen neuen Zustand und protokolliert die Transition einmalig.
     */
    public function transition(
        Absence $absence,
        AbsenceState $target,
        User $actor,
        ?string $reason = null,
    ): Absence {
        $current = AbsenceState::fromLegacy($absence->workflow_status) ?? AbsenceState::NEW;
        if (! $current->canTransitionTo($target)) {
            throw new InvalidArgumentException(
                'Statusübergang von '.$current->label().' zu '.$target->label().' ist nicht zulässig.'
            );
        }
        if ($current === $target) {
            return $absence;
        }

        $key = $absence->getKey();
        if (! is_int($key) && ! is_string($key)) {
            throw new InvalidArgumentException('Abwesenheit besitzt keine gültige Kennung.');
        }

        $absence->suppressWorkflowHistory(true);
        try {
            $attributes = ['workflow_status' => $target->value];
            if ($target === AbsenceState::CHECKED) {
                $attributes['admin_id'] = $actor->id;
                $attributes['checked_at'] = now();
            } elseif ($target === AbsenceState::APPROVED) {
                $attributes['approver_id'] = $actor->id;
                $attributes['approved_at'] = now();
            } elseif ($target === AbsenceState::NEW) {
                $attributes['admin_id'] = null;
                $attributes['approver_id'] = null;
                $attributes['checked_at'] = null;
                $attributes['approved_at'] = null;
            }
            DB::transaction(function () use ($absence, $attributes, $key, $actor, $current, $target, $reason): void {
                $absence->update($attributes);
                $this->history->record(
                    'absence',
                    $key,
                    $actor,
                    'workflow_transition',
                    $current->label(),
                    $target->label(),
                    $reason,
                    [
                        'previous_status' => $current->value,
                        'new_status' => $target->value,
                    ],
                );
            });
        } finally {
            $absence->suppressWorkflowHistory(false);
        }

        return $absence->refresh();
    }
}
