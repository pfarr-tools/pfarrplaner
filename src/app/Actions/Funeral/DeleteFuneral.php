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

namespace App\Actions\Funeral;

use App\Actions\AbstractDeleteAction;
use App\Contracts\Funeral\DeletesFunerals;
use App\Events\Models\Funeral\DeletedFuneral;
use App\Models\People\User;
use App\Models\Rites\Funeral;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht eine Bestattung nach Autorisierung.
 *
 * Die Löschberechtigung wird geprüft und ein DeletedFuneral-Ereignis ausgelöst.
 */
class DeleteFuneral extends AbstractDeleteAction implements DeletesFunerals
{
    /**
     * Löscht eine Bestattung nach Autorisierung.
     *      *
     *      * @param  User  $user  Benutzer mit Löschberechtigung.
     *      * @param  Funeral  $funeral  Zu löschende Bestattung.
     *      * @return bool|null Ergebnis des Löschvorgangs.
     */
    public function delete(User $user, Funeral $funeral): ?bool
    {
        Gate::forUser($user)->authorize('delete', $funeral);

        $result = $this->transaction(static fn (): ?bool => $funeral->delete());

        DeletedFuneral::dispatch($user, $funeral);

        return $result;
    }
}
