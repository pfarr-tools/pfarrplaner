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
use App\Models\OfferingSettlement;
use App\Models\People\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * Führt typisierte, autorisierte und historisierte Statusübergänge der Opferabrechnung aus.
 */
class OfferingSettlementTransitionService
{
    /**
     * Erzeugt den Dienst mit fachlicher Historie.
     */
    public function __construct(private readonly DomainHistoryService $history) {}

    /**
     * Führt einen Übergang transaktional, idempotent und mit Historieneintrag aus.
     *
     * @param  array<string, mixed>  $context  Zusätzlicher strukturierter Kontext.
     *
     * @throws InvalidArgumentException Wenn der Übergang nicht in der Matrix erlaubt ist.
     */
    public function transition(
        OfferingSettlement $settlement,
        OfferingSettlementState $target,
        ?User $actor = null,
        ?string $reason = null,
        array $context = [],
    ): OfferingSettlement {
        $current = OfferingSettlementState::fromLegacy($settlement->status);
        if ($current === null) {
            throw new InvalidArgumentException('Unbekannter Status der Opferabrechnung.');
        }
        if (! $current->canTransitionTo($target)) {
            throw new InvalidArgumentException(
                'Statusübergang von '.$current->label().' zu '.$target->label().' ist nicht zulässig.'
            );
        }
        if ($actor !== null) {
            Gate::forUser($actor)->authorize('transition', $settlement);
        }
        if ($current === $target) {
            return $settlement;
        }
        $key = $settlement->getKey();
        if (! is_int($key) && ! is_string($key)) {
            throw new InvalidArgumentException('Opferabrechnung besitzt keine gültige Kennung.');
        }
        $settlementId = $key;

        return DB::transaction(function () use ($settlement, $settlementId, $current, $target, $actor, $reason, $context): OfferingSettlement {
            $settlement->update(['status' => $target->value]);
            $this->history->record(
                'offering_settlement',
                $settlementId,
                $actor,
                'workflow_transition',
                $current->label(),
                $target->label(),
                $reason,
                array_merge($context, [
                    'previous_status' => $current->value,
                    'new_status' => $target->value,
                ]),
            );

            return $settlement->refresh();
        });
    }
}
