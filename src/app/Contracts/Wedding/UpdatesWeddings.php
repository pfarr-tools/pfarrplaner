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
 * Vertrag für Dienste, die eine bestehende Trauung aktualisieren.
 *
 * Die Umsetzung validiert die Eingaben, prüft die Schreibberechtigung und speichert die geänderten Angaben.
 */
interface UpdatesWeddings
{
    /**
     * Aktualisiert eine Trauung anhand der übergebenen Eingabedaten.
     *
     * @param  User  $user  Handelnde Person, deren Änderungsberechtigung geprüft wird
     * @param  Wedding  $wedding  Zu ändernde Trauung
     * @param  array<string, mixed>  $input  Eingabedaten der Trauung
     * @return Wedding Die gespeicherte Trauung mit den geänderten Werten
     */
    public function update(User $user, Wedding $wedding, array $input): Wedding;
}
