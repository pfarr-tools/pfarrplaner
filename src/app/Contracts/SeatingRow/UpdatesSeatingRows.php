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
 * Vertrag für Dienste, die eine bestehende Sitzreihe ändern.
 *
 * Die Umsetzung prüft die Berechtigung und übernimmt die geänderten Angaben in den Sitzplan.
 */
interface UpdatesSeatingRows
{
    /**
     * Aktualisiert eine Sitzreihe anhand der übergebenen Angaben.
     *
     * @param  User  $user  Handelnde Person, deren Änderungsberechtigung geprüft wird
     * @param  SeatingRow  $seatingRow  Zu ändernde Sitzreihe
     * @param  array<string, mixed>  $input  Neue Bezeichnung, Platzzahl und Aufteilung
     * @return SeatingRow Die gespeicherte Sitzreihe
     */
    public function update(User $user, SeatingRow $seatingRow, array $input): SeatingRow;
}
