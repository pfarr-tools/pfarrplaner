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

namespace App\Actions\SeatingRow;

use App\Actions\AbstractDeleteAction;
use App\Contracts\SeatingRow\DeletesSeatingRows;
use App\Events\Models\SeatingRow\DeletedSeatingRow;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Seating\SeatingRow;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht eine Sitzreihe nach Prüfung des Ortszugriffs.
 */
class DeleteSeatingRow extends AbstractDeleteAction implements DeletesSeatingRows
{
    /**
     * Löscht eine Sitzreihe nach Prüfung des Ortszugriffs.
     *      *
     *      * @param  User  $user  Benutzer mit Ortsberechtigung.
     *      * @param  SeatingRow  $seatingRow  Zu löschende Sitzreihe.
     *      * @return bool Ergebnis des Löschvorgangs.
     */
    public function delete(User $user, SeatingRow $seatingRow): bool
    {
        Gate::forUser($user)->authorize('delete', $seatingRow);

        $location = $seatingRow->seatingSection?->location;
        abort_unless($location instanceof Location, 404);
        $result = (bool) $seatingRow->delete();

        if ($result) {
            DeletedSeatingRow::dispatch($user, $seatingRow);
        }

        return $result;
    }
}
