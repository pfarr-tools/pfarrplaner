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

namespace App\Actions\Funeral;

use App\Actions\AbstractUpdateAction;
use App\Architecture\ModuleRegistry;
use App\Contracts\Funeral\UpdatesFunerals;
use App\Events\Models\Funeral\UpdatedFuneral;
use App\Events\ServiceUpdated;
use App\Models\People\User;
use App\Models\Rites\Funeral;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Aktualisiert eine Bestattung und die Standardwerte ihres Gottesdienstes.
 *
 * Die Eingaben werden normalisiert und validiert, die Schreibrechte für den
 * Gottesdienst geprüft und anschließend ein ServiceUpdated- sowie ein
 * UpdatedFuneral-Ereignis ausgelöst.
 */
class UpdateFuneral extends AbstractUpdateAction implements UpdatesFunerals
{
    use NormalizesFuneralData;

    /**
     * Aktualisiert die Beerdigung und die zugehörigen Dienste.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, Funeral $funeral, array $input): Funeral
    {
        Gate::forUser($user)->authorize('update', $funeral);

        $input = $this->prepareInputForValidation(array_merge([
            'service_id' => $funeral->service_id,
            'buried_name' => $funeral->buried_name,
        ], $input));
        /** @var int|string|null $serviceId */
        $serviceId = $input['service_id'] ?? null;
        $this->authorizeServiceWriteAccess($user, $serviceId);
        /** @var array<string, mixed> $validated */
        $validated = Validator::make($input, app(ModuleRegistry::class)->validationRulesFor(Funeral::class))->validateWithBag('updateFuneral');

        $this->transaction(function () use ($funeral, $validated): void {
            $funeral->update($this->normalizeValidatedInput($validated));
            if ($funeral->service !== null) {
                $funeral->service->setDefaultOfferingValues();
                $funeral->service->save();
            }
        });
        if ($funeral->service !== null) {
            ServiceUpdated::dispatch($funeral->service, $funeral->service->participants);
        }

        UpdatedFuneral::dispatch($user, $funeral);

        return $funeral;
    }
}
