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
use App\Architecture\ModuleRegistry;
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
    /**
     * Aktualisiert einen Sitzbereich.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, SeatingSection $seatingSection, array $input): SeatingSection
    {
        Gate::forUser($user)->authorize('update', $seatingSection);
        /** @var array{location_id: int|string, ...} $input */
        $input = Validator::make($input, app(ModuleRegistry::class)->validationRulesFor(SeatingSection::class))->validateWithBag('updateSeatingSection');

        $location = Location::findOrFail((int) $input['location_id']);
        Gate::forUser($user)->authorize('update', $location);

        $normalizedInput = NormalizesSeatingSectionData::normalize($input);

        $seatingSection->update($normalizedInput);
        UpdatedSeatingSection::dispatch($user, $seatingSection);

        return $seatingSection;
    }
}
