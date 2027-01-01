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

use App\Actions\AbstractUpdateAction;
use App\Architecture\ModuleRegistry;
use App\Contracts\SeatingRow\UpdatesSeatingRows;
use App\Events\Models\SeatingRow\UpdatedSeatingRow;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Seating\SeatingRow;
use App\Models\Seating\SeatingSection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Aktualisiert eine Sitzreihe nach Prüfung des Ortszugriffs.
 */
class UpdateSeatingRow extends AbstractUpdateAction implements UpdatesSeatingRows
{
    /**
     * Aktualisiert eine Sitzreihe.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, SeatingRow $seatingRow, array $input): SeatingRow
    {
        Gate::forUser($user)->authorize('update', $seatingRow);
        /** @var array{seating_section_id: int|string, ...} $input */
        $input = Validator::make($input, app(ModuleRegistry::class)->validationRulesFor(SeatingRow::class))->validateWithBag('updateSeatingRow');

        $section = SeatingSection::findOrFail((int) $input['seating_section_id']);
        $location = $section->location;
        abort_unless($location instanceof Location, 404);
        Gate::forUser($user)->authorize('update', $location);

        $seatingRow->update(NormalizesSeatingRowData::normalize($input));
        UpdatedSeatingRow::dispatch($user, $seatingRow);

        return $seatingRow;
    }
}
