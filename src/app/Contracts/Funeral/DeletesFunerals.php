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

/**
 * Vertrag für Dienste, die eine Bestattung eines Benutzers löschen.
 *
 * Die Umsetzung prüft die Löschberechtigung, entfernt den Datensatz und meldet das Ereignis.
 */
interface DeletesFunerals
{
    /**
     * Löscht eine Bestattung und gibt das Ergebnis des Löschvorgangs zurück.
     *
     * @param  User  $user  Handelnde Person, deren Löschberechtigung geprüft wird
     * @param  Funeral  $funeral  Zu löschende Bestattung
     * @return bool|null Ergebnis des Modell-Löschvorgangs
     *
     * @throws AuthorizationException Bei fehlender Löschberechtigung
     */
    public function delete(User $user, Funeral $funeral): ?bool;
}
