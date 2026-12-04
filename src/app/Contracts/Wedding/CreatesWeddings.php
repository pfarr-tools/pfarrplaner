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
 * Vertrag für Dienste, die eine Trauung aus den Eingabedaten eines Benutzers anlegen.
 *
 * Die Umsetzung prüft die Berechtigung für den zugehörigen Gottesdienst und speichert die neue Trauung.
 */
interface CreatesWeddings
{
    /**
     * Legt eine Trauung für den in den Eingabedaten genannten Gottesdienst an.
     *
     * @param  User  $user  Handelnde Person, deren Berechtigung geprüft wird
     * @param  array<string, mixed>  $input  Eingabedaten einschließlich der Gottesdienstkennung
     * @return Wedding Die neu gespeicherte Trauung
     */
    public function create(User $user, array $input): Wedding;
}
