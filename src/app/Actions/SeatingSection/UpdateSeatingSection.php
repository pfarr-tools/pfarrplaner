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

use App\Actions\AbstractUpdateAction;
use App\Contracts\SeatingSection\UpdatesSeatingSections;
use App\Events\Models\SeatingSection\UpdatedSeatingSection;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Seating\SeatingSection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Ändert die Angaben eines Sitzbereichs.
 *
 * Die Änderungsberechtigung wird für den Sitzbereich und den Ort geprüft, die
 * Eingaben werden normalisiert und gespeichert. Anschließend wird ein
 * UpdatedSeatingSection-Ereignis ausgelöst.
 */
class UpdateSeatingSection extends AbstractUpdateAction implements UpdatesSeatingSections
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
     * Aktualisiert einen Sitzbereich.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, SeatingSection $seatingSection, array $input): SeatingSection
    {
        Gate::forUser($user)->authorize('update', $seatingSection);
        /** @var array{location_id: int|string, ...} $input */
        $input = Validator::make($input, SeatingSection::$validationRules)->validateWithBag('updateSeatingSection');

        $this->location = Location::findOrFail((int) $input['location_id']);
        Gate::forUser($user)->authorize('update', $this->location);

        $normalizedInput = NormalizesSeatingSectionData::normalize($input);

        $seatingSection->update($normalizedInput);
        UpdatedSeatingSection::dispatch($user, $seatingSection);
        $this->messages = ['success' => 'Der Sitzbereich wurde aktualisiert.'];

        return $seatingSection;
    }
}
