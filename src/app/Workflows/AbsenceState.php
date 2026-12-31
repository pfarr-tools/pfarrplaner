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

use App\Models\Leave\Absence;

/**
 * Typisierter Abwesenheitsstatus mit Kompatibilitätsmapping zu den Legacy-Integerwerten.
 */
enum AbsenceState: int
{
    case NEW = Absence::STATUS_NEW;
    case CHECKED = Absence::STATUS_CHECKED;
    case APPROVED = Absence::STATUS_APPROVED;
    case SELF_ADMINISTERED = Absence::STATUS_SELF_ADMINISTERED;
    case SELF_ADMINISTERED_AND_APPROVED = Absence::STATUS_SELF_ADMINISTERED_AND_APPROVED;

    /**
     * Mappt einen Legacy-Statuswert auf das Enum.
     */
    public static function fromLegacy(mixed $value): ?self
    {
        if ($value instanceof self) {
            return $value;
        }
        if (! is_numeric($value)) {
            return null;
        }

        return self::tryFrom((int) $value);
    }

    /**
     * Liefert ein lesbares deutsches Label.
     */
    public function label(): string
    {
        return match ($this) {
            self::NEW => 'Neu',
            self::CHECKED => 'Geprüft',
            self::APPROVED => 'Genehmigt',
            self::SELF_ADMINISTERED => 'Selbst verwaltet',
            self::SELF_ADMINISTERED_AND_APPROVED => 'Selbst verwaltet und genehmigt',
        };
    }

    /**
     * Prüft, ob ein Statuswechsel gemäß Übergangsmatrix zulässig ist.
     */
    public function canTransitionTo(self $target): bool
    {
        if ($this === $target) {
            return true;
        }

        return match ($this) {
            self::NEW => in_array($target, [
                self::CHECKED,
                self::APPROVED,
                self::SELF_ADMINISTERED,
                self::SELF_ADMINISTERED_AND_APPROVED,
            ], true),
            self::CHECKED => in_array($target, [self::NEW, self::APPROVED], true),
            self::APPROVED => $target === self::NEW,
            self::SELF_ADMINISTERED => in_array($target, [self::NEW, self::SELF_ADMINISTERED_AND_APPROVED], true),
            self::SELF_ADMINISTERED_AND_APPROVED => in_array($target, [self::NEW, self::SELF_ADMINISTERED], true),
        };
    }
}
