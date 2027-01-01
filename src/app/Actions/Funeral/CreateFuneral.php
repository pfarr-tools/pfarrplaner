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

use App\Actions\AbstractCreateAction;
use App\Contracts\Funeral\CreatesFunerals;
use App\Events\Models\Funeral\CreatedFuneral;
use App\Models\People\User;
use App\Models\Rites\Funeral;
use App\Models\Service;
use Illuminate\Support\Facades\Gate;

/**
 * Legt eine neue Bestattung mit den Standardwerten des Gottesdienstes an.
 *
 * Der Gottesdienst wird aus den Eingaben ermittelt und die Anlege-Berechtigung
 * dafür geprüft. Nach dem Speichern wird ein CreatedFuneral-Ereignis ausgelöst.
 */
class CreateFuneral extends AbstractCreateAction implements CreatesFunerals
{
    use NormalizesFuneralData;

    /**
     * Create a new Funeral
     *
     * @param  array<string, mixed>  $input
     */
    public function create(User $user, array $input): Funeral
    {
        /** @var int|string $serviceId Kennung des zugehörigen Gottesdienstes. */
        $serviceId = $input['service_id'] ?? $input['service'] ?? 0;
        $service = Service::findOrFail((int) $serviceId);

        Gate::forUser($user)->authorize('create', [Funeral::class, $service]);

        $funeral = $this->transaction(fn (): Funeral => Funeral::create($this->draftDefaults($service)));

        CreatedFuneral::dispatch($user, $funeral);

        return $funeral;
    }
}
