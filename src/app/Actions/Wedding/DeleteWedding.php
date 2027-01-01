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

namespace App\Actions\Wedding;

use App\Actions\AbstractDeleteAction;
use App\Contracts\Wedding\DeletesWeddings;
use App\Events\Models\Wedding\DeletedWedding;
use App\Models\People\User;
use App\Models\Rites\Wedding;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht eine Trauung nach Autorisierung.
 *
 * Die Löschberechtigung wird geprüft und ein DeletedWedding-Ereignis ausgelöst.
 */
class DeleteWedding extends AbstractDeleteAction implements DeletesWeddings
{
    /**
     * Löscht eine Trauung nach Autorisierung.
     *      *
     *      * @param  User  $user  Benutzer mit Löschberechtigung.
     *      * @param  Wedding  $wedding  Zu löschende Trauung.
     *      * @return bool|null Ergebnis des Löschvorgangs.
     */
    public function delete(User $user, Wedding $wedding): ?bool
    {
        Gate::forUser($user)->authorize('delete', $wedding);

        $result = $this->transaction(static fn (): ?bool => $wedding->delete());

        DeletedWedding::dispatch($user, $wedding);

        return $result;
    }
}
