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

use App\Actions\AbstractCreateAction;
use App\Architecture\ModuleRegistry;
use App\Contracts\SeatingRow\CreatesSeatingRows;
use App\Events\Models\SeatingRow\CreatedSeatingRow;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Seating\SeatingRow;
use App\Models\Seating\SeatingSection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Legt eine Sitzreihe nach Prüfung des Ortszugriffs an.
 */
class CreateSeatingRow extends AbstractCreateAction implements CreatesSeatingRows
{
    /**
     * Create a new SeatingRow
     *
     * @param  array<string, mixed>  $input
     */
    public function create(User $user, array $input): SeatingRow
    {
        Gate::forUser($user)->authorize('create', SeatingRow::class);
        /** @var array{seating_section_id: int|string, ...} $input */
        $input = Validator::make($input, app(ModuleRegistry::class)->validationRulesFor(SeatingRow::class))->validateWithBag('createSeatingRow');

        $section = SeatingSection::findOrFail((int) $input['seating_section_id']);
        $location = $section->location;
        abort_unless($location instanceof Location, 404);
        Gate::forUser($user)->authorize('update', $location);

        $seatingRow = SeatingRow::create(NormalizesSeatingRowData::normalize($input));
        CreatedSeatingRow::dispatch($user, $seatingRow);

        return $seatingRow;
    }
}
