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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Vertrag für Dienste, die eine Bestattung aus den Eingabedaten eines Benutzers anlegen.
 *
 * Die Umsetzung prüft die Berechtigung für den zugehörigen Gottesdienst und speichert die neue Bestattung.
 */
interface CreatesFunerals
{
    /**
     * Legt eine Bestattung für den in den Eingabedaten genannten Gottesdienst an.
     *
     * @param  User  $user  Handelnde Person, deren Berechtigung geprüft wird
     * @param  array<string, mixed>  $input  Eingabedaten einschließlich der Gottesdienstkennung
     * @return Funeral Die neu gespeicherte Bestattung
     *
     * @throws ModelNotFoundException Wenn der Gottesdienst nicht existiert
     * @throws AuthorizationException Bei fehlender Berechtigung
     */
    public function create(User $user, array $input): Funeral;
}
