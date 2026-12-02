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
 * Löscht eine Sitzreihe aus einem Sitzbereich.
 *
 * Die Löschberechtigung wird geprüft und der Ort der Reihe für die Zielroute
 * ermittelt; fehlt er, bricht die Aktion mit HTTP 404 ab. Nur bei erfolgreichem
 * Löschen werden ein DeletedSeatingRow-Ereignis und eine Erfolgsmeldung
 * hinterlegt.
 */
class DeleteSeatingRow extends AbstractDeleteAction implements DeletesSeatingRows
{
    protected Location $location;

    /**
     * Gibt die Bearbeitungsseite des Orts mit dem Reiter für Sitzpläne zurück.
     */
    public function redirectTo(): string
    {
        return route('admin.location.edit', ['modelId' => $this->location->id, 'tab' => 'seating']);
    }

    /**
     * Löscht die Sitzreihe und merkt ihren Ort für die Zielroute vor.
     *
     * @param  User  $user  Benutzer, dessen Löschberechtigung geprüft wird.
     * @param  SeatingRow  $seatingRow  Zu löschende Sitzreihe.
     * @return bool ob der Löschvorgang erfolgreich war.
     */
    public function delete(User $user, SeatingRow $seatingRow): bool
    {
        Gate::forUser($user)->authorize('delete', $seatingRow);

        $location = $seatingRow->seatingSection?->location;
        abort_unless($location instanceof Location, 404);
        $this->location = $location;
        $result = (bool) $seatingRow->delete();

        if ($result) {
            DeletedSeatingRow::dispatch($user, $seatingRow);
            $this->messages = ['success' => 'Die Sitzreihe wurde gelöscht.'];
        }

        return $result;
    }
}
