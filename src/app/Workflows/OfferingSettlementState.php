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

/**
 * Typisierter Status einer elektronischen Opferabrechnung.
 */
enum OfferingSettlementState: string
{
    case PENDING = 'pending';
    case FINALIZED = 'finalized';

    /**
     * Mappt einen gespeicherten Status auf das Enum.
     */
    public static function fromLegacy(mixed $value): ?self
    {
        if ($value instanceof self) {
            return $value;
        }

        return is_string($value) ? self::tryFrom($value) : null;
    }

    /**
     * Liefert ein lesbares deutsches Label.
     */
    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'In Finalisierung',
            self::FINALIZED => 'Abgeschlossen',
        };
    }

    /**
     * Prüft, ob ein Statuswechsel zulässig ist.
     */
    public function canTransitionTo(self $target): bool
    {
        if ($this === $target) {
            return true;
        }

        return $this === self::PENDING && $target === self::FINALIZED;
    }
}
