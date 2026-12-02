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
 * Löscht einen Sitzbereich eines Orts.
 *
 * Die Löschberechtigung wird geprüft und der Ort für die Zielroute ermittelt;
 * fehlt er, bricht die Aktion mit HTTP 404 ab. Nur bei erfolgreichem Löschen
 * werden ein DeletedSeatingSection-Ereignis und eine Erfolgsmeldung hinterlegt.
 */
class DeleteSeatingSection extends AbstractDeleteAction implements DeletesSeatingSections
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
     * Löscht den Sitzbereich und merkt seinen Ort für die Zielroute vor.
     *
     * @param  User  $user  Benutzer, dessen Löschberechtigung geprüft wird.
     * @param  SeatingSection  $seatingSection  Zu löschender Sitzbereich.
     * @return bool ob der Löschvorgang erfolgreich war.
     */
    public function delete(User $user, SeatingSection $seatingSection): bool
    {
        Gate::forUser($user)->authorize('delete', $seatingSection);

        $location = $seatingSection->location;
        abort_unless($location instanceof Location, 404);
        $this->location = $location;
        $result = (bool) $seatingSection->delete();

        if ($result) {
            DeletedSeatingSection::dispatch($user, $seatingSection);
            $this->messages = ['success' => 'Der Sitzbereich wurde gelöscht.'];
        }

        return $result;
    }
}
