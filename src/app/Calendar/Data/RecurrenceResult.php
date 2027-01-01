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

/**
 * Ergebnis einer Serienexpansion inklusive Abdeckungswarnungen.
 */
final readonly class RecurrenceResult
{
    /**
     * @param  list<RecurrenceOccurrence>  $occurrences  Aufgelöste Vorkommen.
     * @param  list<string>  $warnings  Hinweise auf fehlende Ferien-/Feiertagsabdeckung.
     * @param  list<string>  $excludedRecurrenceIds  Ausgeschlossene Ursprungs-IDs (Absagen/Ferienregeln).
     */
    public function __construct(
        public array $occurrences,
        public array $warnings = [],
        public bool $coverageComplete = true,
        public array $excludedRecurrenceIds = [],
    ) {}
}
