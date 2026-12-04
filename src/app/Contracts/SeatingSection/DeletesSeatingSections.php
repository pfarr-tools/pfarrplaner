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

namespace App\Contracts\SeatingSection;

use App\Models\People\User;
use App\Models\Seating\SeatingSection;

/**
 * Vertrag für Dienste, die einen Sitzbereich löschen.
 *
 * Die Umsetzung prüft die Löschberechtigung und entfernt den Sitzbereich samt abhängiger Sitzreihen.
 */
interface DeletesSeatingSections
{
    /**
     * Löscht einen Sitzbereich und meldet das Ergebnis.
     *
     * @param  User  $user  Handelnde Person, deren Löschberechtigung geprüft wird
     * @param  SeatingSection  $seatingSection  Zu löschender Sitzbereich
     * @return bool True, wenn der Sitzbereich gelöscht wurde, sonst false
     */
    public function delete(User $user, SeatingSection $seatingSection): bool;
}
