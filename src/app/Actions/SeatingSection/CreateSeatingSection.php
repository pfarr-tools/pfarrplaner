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

use App\Actions\AbstractCreateAction;
use App\Contracts\SeatingSection\CreatesSeatingSections;
use App\Events\Models\SeatingSection\CreatedSeatingSection;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Seating\SeatingSection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Legt einen neuen Sitzbereich an einem Ort an.
 *
 * Die Anlege-Berechtigung wird für den Sitzbereich und zusätzlich für den Ort
 * geprüft. Der Ort wird für die Zielroute gemerkt, die Eingaben werden
 * normalisiert und ein CreatedSeatingSection-Ereignis ausgelöst.
 */
class CreateSeatingSection extends AbstractCreateAction implements CreatesSeatingSections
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
     * @param  array<string, mixed>  $input
     */
    public function create(User $user, array $input): SeatingSection
    {
        Gate::forUser($user)->authorize('create', SeatingSection::class);
        /** @var array{location_id: int|string, ...} $input */
        $input = Validator::make($input, SeatingSection::$validationRules)->validateWithBag('createSeatingSection');

        $this->location = Location::findOrFail((int) $input['location_id']);
        Gate::forUser($user)->authorize('update', $this->location);

        $normalizedInput = NormalizesSeatingSectionData::normalize($input);

        $seatingSection = SeatingSection::create($normalizedInput);
        CreatedSeatingSection::dispatch($user, $seatingSection);
        $this->messages = ['success' => 'Der Sitzbereich wurde gespeichert.'];

        return $seatingSection;
    }
}
