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

namespace App\Calendar\Contracts;

use Carbon\CarbonInterface;

/**
 * Liefert lokal persistierte regionale Ferien- und Feiertagsdaten ohne externe Abfragen.
 */
interface SchoolHolidayProvider
{
    /**
     * Prüft, ob für Bundesland und Jahr vollständige Feriendaten lokal vorliegen.
     */
    public function hasCoverage(string $state, int $year): bool;

    /**
     * Prüft, ob ein Kalendertag in den Schulferien des Bundeslandes liegt.
     */
    public function isSchoolHoliday(CarbonInterface $date, string $state): bool;

    /**
     * Prüft, ob für Bundesland und Jahr vollständige Feiertagsdaten lokal vorliegen.
     */
    public function hasPublicHolidayCoverage(string $state, int $year): bool;

    /**
     * Prüft, ob ein Kalendertag ein gesetzlicher Feiertag des Bundeslandes ist.
     */
    public function isPublicHoliday(CarbonInterface $date, string $state): bool;
}
