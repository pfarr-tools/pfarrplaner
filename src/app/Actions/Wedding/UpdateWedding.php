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

namespace App\Actions\Wedding;

use App\Actions\AbstractUpdateAction;
use App\Architecture\ModuleRegistry;
use App\Contracts\Wedding\UpdatesWeddings;
use App\Events\Models\Wedding\UpdatedWedding;
use App\Events\ServiceUpdated;
use App\Models\People\User;
use App\Models\Rites\Wedding;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Aktualisiert eine Trauung und die Standardwerte ihres Gottesdienstes.
 *
 * Die Eingaben werden normalisiert und validiert, die Schreibrechte für den
 * Gottesdienst geprüft und anschließend ein ServiceUpdated- sowie ein
 * UpdatedWedding-Ereignis ausgelöst.
 */
class UpdateWedding extends AbstractUpdateAction implements UpdatesWeddings
{
    use NormalizesWeddingData;

    /**
     * Aktualisiert die Hochzeit und die zugehörigen Dienste.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, Wedding $wedding, array $input): Wedding
    {
        Gate::forUser($user)->authorize('update', $wedding);

        $input = $this->prepareInputForValidation(array_merge($wedding->only($wedding->getFillable()), $input));
        $serviceId = $input['service_id'] ?? null;
        $this->authorizeServiceWriteAccess($user, is_int($serviceId) || is_string($serviceId) ? $serviceId : null);
        /** @var array<string, mixed> $validated */
        $validated = Validator::make($input, app(ModuleRegistry::class)->validationRulesFor(Wedding::class))->validateWithBag('updateWedding');

        $this->transaction(function () use ($wedding, $validated): void {
            $wedding->update($this->normalizeValidatedInput($validated));
            if ($wedding->service !== null) {
                $wedding->service->setDefaultOfferingValues();
                $wedding->service->save();
            }
        });
        if ($wedding->service !== null) {
            ServiceUpdated::dispatch($wedding->service, $wedding->service->participants);
        }

        UpdatedWedding::dispatch($user, $wedding);

        return $wedding;
    }
}
