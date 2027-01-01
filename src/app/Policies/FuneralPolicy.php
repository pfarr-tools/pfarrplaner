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
use App\Models\Rites\Funeral;
use App\Models\Service;
use App\Services\RoleService;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Regelt den Zugriff auf Bestattungen über gd-bearbeiten und die beschreibbaren Städte des Gottesdienstes.
 *
 * Ohne konkrete Bestattung genügt die Grundberechtigung zum Anlegen.
 */
class FuneralPolicy
{
    use HandlesAuthorization;

    /**
     * Erlaubt den Zugriff auf die Bestattungsübersicht genau dann, wenn neue Bestattungen angelegt werden dürfen.
     *
     * @param  User  $user  Anfragender Benutzer
     * @return bool Ergebnis der create-Berechtigung
     */
    public function index(User $user): bool
    {
        return $this->create($user);
    }

    /**
     * Prüft, ob der Gottesdienst vorhanden und die Stadt des Benutzers beschreibbar oder der Benutzer Administrator ist.
     *
     * @param  User  $user  Zu prüfender Benutzer
     * @param  Service|null  $service  Gottesdienst der Bestattung oder null
     * @return bool true bei ausreichender Stadt- beziehungsweise Administratorberechtigung
     */
    protected function hasServicePermission(User $user, ?Service $service): bool
    {
        if ($service === null) {
            return false;
        }

        return $user->isAdmin || $user->writableCities->pluck('id')->contains($service->city_id);
    }

    /**
     * Erlaubt das Anlegen einer Bestattung mit gd-bearbeiten, sofern kein nicht berechtigter Gottesdienst vorgegeben ist.
     *
     * Ohne Gottesdienst genügt die Grundberechtigung; mit Gottesdienst gilt zusätzlich die Stadtprüfung.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Service|null  $service  Vorgesehener Gottesdienst oder null
     * @return bool true, wenn die Bestattung angelegt werden darf
     */
    public function create(User $user, ?Service $service = null): bool
    {
        if (! $user->hasPermissionTo(RoleService::PERMISSION_SERVICE_EDIT)) {
            return false;
        }

        return ($service === null) || $this->hasServicePermission($user, $service);
    }

    /**
     * Erlaubt das Ändern einer Bestattung nur mit gd-bearbeiten und Bearbeitungsrecht am zugehörigen Gottesdienst.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Funeral|null  $funeral  Zu ändernde Bestattung oder null
     * @return bool true, wenn beide Bedingungen erfüllt sind
     */
    public function update(User $user, ?Funeral $funeral = null): bool
    {
        return $user->hasPermissionTo(RoleService::PERMISSION_SERVICE_EDIT)
            && ($funeral !== null)
            && $this->hasServicePermission($user, $funeral->service);
    }

    /**
     * Erlaubt das Löschen einer Bestattung unter denselben Bedingungen wie das Ändern.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Funeral|null  $funeral  Zu löschende Bestattung oder null
     * @return bool Ergebnis der update-Berechtigung
     */
    public function delete(User $user, ?Funeral $funeral = null): bool
    {
        return $this->update($user, $funeral);
    }

    /**
     * Erlaubt das Wiederherstellen einer gelöschten Bestattung unter denselben Bedingungen wie das Löschen.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Funeral|null  $funeral  Wiederherzustellende Bestattung oder null
     * @return bool Ergebnis der delete-Berechtigung
     */
    public function restore(User $user, ?Funeral $funeral = null): bool
    {
        return $this->delete($user, $funeral);
    }

    /**
     * Erlaubt das endgültige Löschen einer Bestattung unter denselben Bedingungen wie das Löschen.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Funeral|null  $funeral  Endgültig zu löschende Bestattung oder null
     * @return bool Ergebnis der delete-Berechtigung
     */
    public function forceDelete(User $user, ?Funeral $funeral = null): bool
    {
        return $this->delete($user, $funeral);
    }
}
