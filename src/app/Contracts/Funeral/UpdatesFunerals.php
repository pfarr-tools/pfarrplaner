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

namespace App\Contracts\Funeral;

use App\Models\People\User;
use App\Models\Rites\Funeral;

/**
 * Vertrag für Dienste, die eine bestehende Bestattung aktualisieren.
 *
 * Die Umsetzung validiert die Eingaben, prüft die Schreibberechtigung für den Gottesdienst und speichert die geänderten Angaben.
 */
interface UpdatesFunerals
{
    /**
     * Aktualisiert eine Bestattung anhand der übergebenen Eingabedaten.
     *
     * @param  User  $user  Handelnde Person, deren Änderungsberechtigung geprüft wird
     * @param  Funeral  $funeral  Zu ändernde Bestattung
     * @param  array<string, mixed>  $input  Validierte Eingabedaten der Bestattung
     * @return Funeral Die gespeicherte Bestattung mit den geänderten Werten
     */
    public function update(User $user, Funeral $funeral, array $input): Funeral;
}
