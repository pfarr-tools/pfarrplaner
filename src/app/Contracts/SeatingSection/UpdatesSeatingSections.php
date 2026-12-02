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
 * Vertrag für Dienste, die einen bestehenden Sitzbereich ändern.
 *
 * Die Umsetzung prüft die Berechtigung und übernimmt die geänderten Angaben in den Sitzplan.
 */
interface UpdatesSeatingSections
{
    /**
     * Aktualisiert einen Sitzbereich anhand der übergebenen Angaben.
     *
     * @param  User  $user  Handelnde Person, deren Änderungsberechtigung geprüft wird
     * @param  SeatingSection  $seatingSection  Zu ändernder Sitzbereich
     * @param  array<string, mixed>  $input  Neuer Titel, Sitzmodell und Priorität
     * @return SeatingSection Der gespeicherte Sitzbereich
     */
    public function update(User $user, SeatingSection $seatingSection, array $input): SeatingSection;
}
