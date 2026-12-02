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
 * Vertrag für Dienste, die eine Sitzreihe in einem Sitzbereich anlegen.
 *
 * Die Umsetzung prüft die Berechtigung der handelnden Person und speichert die neue Sitzreihe.
 */
interface CreatesSeatingRows
{
    /**
     * Legt eine Sitzreihe aus den übergebenen Angaben an.
     *
     * @param  User  $user  Handelnde Person, deren Berechtigung geprüft wird
     * @param  array<string, mixed>  $input  Angaben zu Sitzbereich, Bezeichnung und Platzzahl
     * @return SeatingRow Die neu gespeicherte Sitzreihe
     */
    public function create(User $user, array $input): SeatingRow;
}
