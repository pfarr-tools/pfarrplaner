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

use App\Models\OfferingSettlement;
use App\Models\Service;
use Carbon\CarbonInterface;
use LogicException;
use RuntimeException;

/**
 * Kapselt Abschluss-Sperren und Korrekturfristen der Opferabrechnung.
 */
class OfferingSettlementGuard
{
    /** @var list<string> Geschützte Opferfelder eines abgeschlossenen Gottesdiensts. */
    private const PROTECTED_FIELDS = [
        'offering_amount',
        'offering_denominations',
        'offering_goal',
        'offering_description',
        'offering_type',
        'offerings_counter1',
        'offerings_counter2',
    ];

    /**
     * Verweigert Änderungen an geschützten Opferfeldern eines finalisierten Gottesdiensts.
     *
     * @throws LogicException Wenn bereits eine abgeschlossene Opferabrechnung existiert.
     */
    public function assertOfferingsEditable(Service $service): void
    {
        if ($service->isDirty(self::PROTECTED_FIELDS) && $this->isFinalized($service)) {
            throw new LogicException('Eine finalisierte Opferabrechnung kann nur über eine neue Revision geändert werden.');
        }
    }

    /**
     * Prüft, ob für einen Gottesdienst bereits eine abgeschlossene Abrechnung vorliegt.
     */
    public function isFinalized(Service $service): bool
    {
        return OfferingSettlement::query()
            ->where('service_id', $service->getKey())
            ->where('status', OfferingSettlementState::FINALIZED->value)
            ->exists();
    }

    /**
     * Prüft, ob eine abgeschlossene Opferabrechnung innerhalb der Korrekturfrist korrigiert werden darf.
     *
     * @throws LogicException Wenn die Abrechnung nicht abgeschlossen ist oder die Frist abgelaufen ist.
     */
    public function assertCorrectionAllowed(OfferingSettlement $settlement, ?CarbonInterface $now = null): void
    {
        if (OfferingSettlementState::fromLegacy($settlement->status) !== OfferingSettlementState::FINALIZED) {
            throw new LogicException('Nur abgeschlossene Opferabrechnungen können über eine Revision korrigiert werden.');
        }
        $configuredDays = config('workflows.offering_settlement.correction_deadline_days');
        if ($configuredDays === null || $configuredDays === '') {
            return;
        }
        if (! is_numeric($configuredDays) || (int) $configuredDays < 0) {
            throw new RuntimeException('Die Korrekturfrist der Opferabrechnung ist ungültig konfiguriert.');
        }
        $finalizedAt = $settlement->finalized_at;
        if (! $finalizedAt instanceof CarbonInterface) {
            return;
        }
        $reference = $now ?? now();
        $deadline = $finalizedAt->copy()->addDays((int) $configuredDays);
        if ($deadline->lt($reference)) {
            throw new LogicException('Die Frist für Korrekturen der Opferabrechnung ist abgelaufen.');
        }
    }
}
