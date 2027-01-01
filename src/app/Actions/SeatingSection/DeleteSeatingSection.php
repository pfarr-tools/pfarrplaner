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

namespace App\Actions\SeatingSection;

use App\Actions\AbstractDeleteAction;
use App\Contracts\SeatingSection\DeletesSeatingSections;
use App\Events\Models\SeatingSection\DeletedSeatingSection;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Seating\SeatingSection;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht einen Sitzbereich nach Prüfung des Ortszugriffs.
 */
class DeleteSeatingSection extends AbstractDeleteAction implements DeletesSeatingSections
{
    /**
     * Löscht einen Sitzbereich nach Prüfung des Ortszugriffs.
     *      *
     *      * @param  User  $user  Benutzer mit Ortsberechtigung.
     *      * @param  SeatingSection  $seatingSection  Zu löschender Sitzbereich.
     *      * @return bool Ergebnis des Löschvorgangs.
     */
    public function delete(User $user, SeatingSection $seatingSection): bool
    {
        Gate::forUser($user)->authorize('delete', $seatingSection);

        $location = $seatingSection->location;
        abort_unless($location instanceof Location, 404);
        $result = (bool) $seatingSection->delete();

        if ($result) {
            DeletedSeatingSection::dispatch($user, $seatingSection);
        }

        return $result;
    }
}
