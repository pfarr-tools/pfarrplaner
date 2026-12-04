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
 * Vertrag für Dienste, die einen Sitzbereich an einem Ort anlegen.
 *
 * Die Umsetzung prüft die Berechtigung der handelnden Person und speichert den neuen Sitzbereich.
 */
interface CreatesSeatingSections
{
    /**
     * Legt einen Sitzbereich aus den übergebenen Angaben an.
     *
     * @param  User  $user  Handelnde Person, deren Berechtigung geprüft wird
     * @param  array<string, mixed>  $input  Angaben zu Ort, Titel und Sitzmodell
     * @return SeatingSection Der neu gespeicherte Sitzbereich
     */
    public function create(User $user, array $input): SeatingSection;
}
