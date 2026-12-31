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

namespace App\Calendar\Services;

use App\Calendar\Contracts\SchoolHolidayProvider;
use App\Models\Calendar\CalendarHolidayCoverage;
use App\Models\Calendar\PublicHoliday;
use App\Models\Calendar\SchoolHolidayPeriod;
use Carbon\CarbonInterface;

/**
 * Liest regionale Ferien und Feiertage ausschließlich aus der lokalen Datenbank.
 */
class LocalSchoolHolidayProvider implements SchoolHolidayProvider
{
    /**
     * Prüft den lokalen Abdeckungsnachweis für Schulferien.
     */
    public function hasCoverage(string $state, int $year): bool
    {
        return CalendarHolidayCoverage::query()
            ->where('state', $state)
            ->where('year', $year)
            ->where('kind', 'school')
            ->exists();
    }

    /**
     * Prüft, ob ein Tag in einem gespeicherten Schulferienzeitraum liegt.
     */
    public function isSchoolHoliday(CarbonInterface $date, string $state): bool
    {
        $day = $date->copy()->setTimezone('Europe/Berlin')->toDateString();

        return SchoolHolidayPeriod::query()
            ->where('state', $state)
            ->whereDate('starts_on', '<=', $day)
            ->whereDate('ends_on', '>=', $day)
            ->exists();
    }

    /**
     * Prüft den lokalen Abdeckungsnachweis für gesetzliche Feiertage.
     */
    public function hasPublicHolidayCoverage(string $state, int $year): bool
    {
        return CalendarHolidayCoverage::query()
            ->where('state', $state)
            ->where('year', $year)
            ->where('kind', 'public')
            ->exists();
    }

    /**
     * Prüft, ob ein Tag als gesetzlicher Feiertag gespeichert ist.
     */
    public function isPublicHoliday(CarbonInterface $date, string $state): bool
    {
        $day = $date->copy()->setTimezone('Europe/Berlin')->toDateString();

        return PublicHoliday::query()
            ->where('state', $state)
            ->whereDate('date', $day)
            ->exists();
    }
}
