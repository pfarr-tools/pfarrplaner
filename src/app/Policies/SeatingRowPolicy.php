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
use App\Models\Seating\SeatingRow;
use App\Services\RoleService;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Regelt den Zugriff auf Sitzreihen über die Rechte am zugehörigen Veranstaltungsort.
 *
 * Super-Administratoren umgehen alle Prüfungen; das Anlegen setzt eine beschreibbare Stadt voraus.
 */
class SeatingRowPolicy
{
    use HandlesAuthorization;

    /**
     * Gewährt Super-Administratoren ohne weitere Prüfung jede Aktion auf Sitzreihen.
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
     * Erlaubt den Zugriff auf die Sitzreihenübersicht, wenn der Benutzer mindestens eine beschreibbare Stadt hat.
     *
     * @param  User  $user  Anfragender Benutzer
     * @return bool true bei mindestens einer beschreibbaren Stadt
     */
    public function index(User $user): bool
    {
        return count($user->writableCities) > 0;
    }

    /**
     * Erlaubt das Auflisten von Sitzreihen unter derselben Stadtbedingung wie die Übersicht.
     *
     * @param  User  $user  Anfragender Benutzer
     * @return bool Ergebnis der index-Berechtigung
     */
    public function viewAny(User $user): bool
    {
        return $this->index($user);
    }

    /**
     * Erlaubt das Anlegen einer Sitzreihe, wenn der Benutzer mindestens eine beschreibbare Stadt hat.
     *
     * @param  User  $user  Anfragender Benutzer
     * @return bool true bei mindestens einer beschreibbaren Stadt
     */
    public function create(User $user): bool
    {
        return count($user->writableCities) > 0;
    }

    /**
     * Erlaubt das Ändern einer Sitzreihe nur über das Bearbeitungsrecht am zugehörigen Veranstaltungsort.
     *
     * Ohne zugeordneten Abschnitt oder Ort wird die Änderung verweigert.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  SeatingRow  $seatingRow  Zu ändernde Sitzreihe
     * @return bool Ergebnis der update-Berechtigung am Ort
     */
    public function update(User $user, SeatingRow $seatingRow): bool
    {
        $location = $seatingRow->seatingSection?->location;

        return $location !== null && $user->can('update', $location);
    }

    /**
     * Erlaubt das Löschen einer Sitzreihe nur über das Löschrecht am zugehörigen Veranstaltungsort.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  SeatingRow  $seatingRow  Zu löschende Sitzreihe
     * @return bool Ergebnis der delete-Berechtigung am Ort
     */
    public function delete(User $user, SeatingRow $seatingRow): bool
    {
        $location = $seatingRow->seatingSection?->location;

        return $location !== null && $user->can('delete', $location);
    }
}
