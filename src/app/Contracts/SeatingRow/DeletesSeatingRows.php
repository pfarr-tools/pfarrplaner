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

namespace App\Contracts\SeatingRow;

use App\Models\People\User;
use App\Models\Seating\SeatingRow;

/**
 * Vertrag für Dienste, die eine Sitzreihe löschen.
 *
 * Die Umsetzung prüft die Löschberechtigung und entfernt die Sitzreihe aus dem Sitzplan.
 */
interface DeletesSeatingRows
{
    /**
     * Löscht eine Sitzreihe und meldet das Ergebnis.
     *
     * @param  User  $user  Handelnde Person, deren Löschberechtigung geprüft wird
     * @param  SeatingRow  $seatingRow  Zu löschende Sitzreihe
     * @return bool True, wenn die Sitzreihe gelöscht wurde, sonst false
     */
    public function delete(User $user, SeatingRow $seatingRow): bool;
}
