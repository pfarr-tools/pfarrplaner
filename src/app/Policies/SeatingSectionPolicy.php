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

namespace App\Policies;

use App\Models\People\User;
use App\Models\Seating\SeatingSection;
use App\Services\RoleService;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Regelt den Zugriff auf Sitzabschnitte über die Rechte am zugehörigen Veranstaltungsort.
 *
 * Super-Administratoren umgehen alle Prüfungen; das Anlegen setzt eine beschreibbare Stadt voraus.
 */
class SeatingSectionPolicy
{
    use HandlesAuthorization;

    /**
     * Gewährt Super-Administratoren ohne weitere Prüfung jede Aktion auf Sitzabschnitte.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  string  $ability  Name der angefragten Aktion
     * @return bool|null true für Super-Administratoren, sonst null für die reguläre Prüfung
     */
    public function before(User $user, string $ability): ?bool
    {
        return $user->hasRole(RoleService::ROLE_SUPER_ADMIN) ? true : null;
    }

    /**
     * Erlaubt den Zugriff auf die Sitzabschnittsübersicht, wenn der Benutzer mindestens eine beschreibbare Stadt hat.
     *
     * @param  User  $user  Anfragender Benutzer
     * @return bool true bei mindestens einer beschreibbaren Stadt
     */
    public function index(User $user): bool
    {
        return count($user->writableCities) > 0;
    }

    /**
     * Erlaubt das Auflisten von Sitzabschnitten unter derselben Stadtbedingung wie die Übersicht.
     *
     * @param  User  $user  Anfragender Benutzer
     * @return bool Ergebnis der index-Berechtigung
     */
    public function viewAny(User $user): bool
    {
        return $this->index($user);
    }

    /**
     * Erlaubt das Anlegen eines Sitzabschnitts, wenn der Benutzer mindestens eine beschreibbare Stadt hat.
     *
     * @param  User  $user  Anfragender Benutzer
     * @return bool true bei mindestens einer beschreibbaren Stadt
     */
    public function create(User $user): bool
    {
        return count($user->writableCities) > 0;
    }

    /**
     * Erlaubt das Ändern eines Sitzabschnitts nur über das Bearbeitungsrecht am zugehörigen Ort.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  SeatingSection  $seatingSection  Zu ändernder Sitzabschnitt
     * @return bool Ergebnis der update-Berechtigung am Ort
     */
    public function update(User $user, SeatingSection $seatingSection): bool
    {
        return $user->can('update', $seatingSection->location);
    }

    /**
     * Erlaubt das Löschen eines Sitzabschnitts nur über das Löschrecht am zugehörigen Ort.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  SeatingSection  $seatingSection  Zu löschender Sitzabschnitt
     * @return bool Ergebnis der delete-Berechtigung am Ort
     */
    public function delete(User $user, SeatingSection $seatingSection): bool
    {
        return $user->can('delete', $seatingSection->location);
    }
}
