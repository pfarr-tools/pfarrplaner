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

namespace App\Contracts\Wedding;

use App\Models\People\User;
use App\Models\Rites\Wedding;

/**
 * Vertrag für Dienste, die eine Trauung eines Benutzers löschen.
 *
 * Die Umsetzung prüft die Löschberechtigung, entfernt den Datensatz und meldet das Ereignis.
 */
interface DeletesWeddings
{
    /**
     * Löscht eine Trauung und gibt das Ergebnis des Löschvorgangs zurück.
     *
     * @param  User  $user  Handelnde Person, deren Löschberechtigung geprüft wird
     * @param  Wedding  $wedding  Zu löschende Trauung
     * @return bool|null Ergebnis des Modell-Löschvorgangs
     */
    public function delete(User $user, Wedding $wedding): ?bool;
}
