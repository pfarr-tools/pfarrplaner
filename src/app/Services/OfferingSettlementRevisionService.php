<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $
 */

namespace App\Services;

use App\Audit\DomainHistoryService;
use App\Models\OfferingSettlement;
use App\Models\OfferingSettlementCorrection;
use App\Models\People\User;
use App\Models\Service;
use App\Workflows\OfferingSettlementGuard;
use App\Workflows\OfferingSettlementState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use LogicException;

/**
 * Reopen a finalized offering through an audited correction workflow.
 */
class OfferingSettlementRevisionService
{
    /**
     * Erzeugt den Revisionsdienst mit Abschlussprüfung und fachlicher Historie.
     */
    public function __construct(
        private readonly OfferingSettlementGuard $guard,
        private readonly DomainHistoryService $history,
    ) {}

    /**
     * Reset mutable offering fields after recording an authorized correction.
     *
     * @param  Service  $service  Finalized service to correct.
     * @param  string  $reason  Human-readable correction reason.
     * @param  User  $user  Responsible authorized user.
     * @return Service Reset service ready for a new signed submission.
     */
    public function create(Service $service, string $reason, User $user): Service
    {
        Gate::forUser($user)->authorize('update', $service);
        if (trim($reason) === '') {
            throw new LogicException('Eine Begründung für die Korrektur ist erforderlich.');
        }
        $previous = OfferingSettlement::query()
            ->where('service_id', $service->id)
            ->where('status', OfferingSettlementState::FINALIZED->value)
            ->latest('revision')
            ->firstOrFail();
        Gate::forUser($user)->authorize('correct', $previous);
        $this->guard->assertCorrectionAllowed($previous);

        return DB::transaction(function () use ($service, $reason, $user, $previous): Service {
            $correction = OfferingSettlementCorrection::query()->create([
                'service_id' => $service->id,
                'previous_settlement_id' => $previous->id,
                'user_id' => $user->id,
                'reason' => trim($reason),
            ]);
            $this->history->record(
                'offering_settlement',
                (string) $previous->id,
                $user,
                'correction_reopened',
                OfferingSettlementState::FINALIZED->label(),
                'Korrektur',
                trim($reason),
                [
                    'service_id' => $service->id,
                    'revision' => $previous->revision,
                    'correction_id' => $correction->getKey(),
                ],
            );

            Service::withoutEvents(static function () use ($service): void {
                $service->update([
                    'offering_amount' => '',
                    'offering_denominations' => null,
                    'offerings_counter1' => '',
                    'offerings_counter2' => '',
                ]);
            });

            return $service->refresh();
        });
    }
}
