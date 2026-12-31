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

namespace App\Calendar\Data;

use Carbon\CarbonImmutable;

/**
 * Ein konkretes Vorkommen einer Terminserie mit stabiler Ursprungsidentität.
 */
final readonly class RecurrenceOccurrence
{
    /**
     * @param  string  $recurrenceId  Stabile Ursprungs-ID (RECURRENCE-ID in lokaler Zeit).
     * @param  array<string, mixed>  $overrides  Abweichende Eigenschaften einer individuellen Ausnahme.
     */
    public function __construct(
        public string $recurrenceId,
        public CarbonImmutable $originalStartsAt,
        public CarbonImmutable $originalEndsAt,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public bool $allDay,
        public bool $isException = false,
        public bool $isExplicitAddition = false,
        public array $overrides = [],
    ) {}
}
