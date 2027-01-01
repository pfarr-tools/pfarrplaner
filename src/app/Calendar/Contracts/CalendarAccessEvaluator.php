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

use App\Calendar\Data\CalendarAccessContext;
use App\Models\Calendar\CalendarEntry;
use App\Models\People\User;

/**
 * Stabile Schnittstelle für kontextbezogene Kalenderzugriffsentscheidungen.
 */
interface CalendarAccessEvaluator
{
    /**
     * Erzeugt den Zugriffskontext für Benutzer oder Gast.
     *
     * @param  list<int|string>  $viewableAbsenceUserIds  Explizit für Abwesenheitsleser freigegebene Konten.
     */
    public function forUser(?User $user, array $viewableAbsenceUserIds = []): CalendarAccessContext;

    /**
     * Prüft die Sichtbarkeit eines Eintrags im Kontext.
     */
    public function canView(CalendarEntry $entry, CalendarAccessContext $context): bool;
}
