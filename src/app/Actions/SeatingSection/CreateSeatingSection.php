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
use App\Architecture\ModuleRegistry;
use App\Contracts\SeatingSection\CreatesSeatingSections;
use App\Events\Models\SeatingSection\CreatedSeatingSection;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Seating\SeatingSection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Legt einen Sitzbereich nach Prüfung des Ortszugriffs an.
 */
class CreateSeatingSection extends AbstractCreateAction implements CreatesSeatingSections
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function create(User $user, array $input): SeatingSection
    {
        Gate::forUser($user)->authorize('create', SeatingSection::class);
        /** @var array{location_id: int|string, ...} $input */
        $input = Validator::make($input, app(ModuleRegistry::class)->validationRulesFor(SeatingSection::class))->validateWithBag('createSeatingSection');

        $location = Location::findOrFail((int) $input['location_id']);
        Gate::forUser($user)->authorize('update', $location);

        $normalizedInput = NormalizesSeatingSectionData::normalize($input);

        $seatingSection = SeatingSection::create($normalizedInput);
        CreatedSeatingSection::dispatch($user, $seatingSection);

        return $seatingSection;
    }
}
