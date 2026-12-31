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

use App\Actions\AbstractCreateAction;
use App\Contracts\Wedding\CreatesWeddings;
use App\Events\Models\Wedding\CreatedWedding;
use App\Models\People\User;
use App\Models\Rites\Wedding;
use App\Models\Service;
use Illuminate\Support\Facades\Gate;

/**
 * Legt eine neue Trauung mit den Standardwerten des Gottesdienstes an.
 *
 * Der Gottesdienst wird aus den Eingaben ermittelt und die Anlege-Berechtigung
 * dafür geprüft. Nach dem Speichern wird ein CreatedWedding-Ereignis ausgelöst.
 */
class CreateWedding extends AbstractCreateAction implements CreatesWeddings
{
    use NormalizesWeddingData;

    /**
     * Gibt keine eigene Zielroute zurück.
     *
     * Nach dem Anlegen einer Trauung wird die Übersicht des Starts verwendet.
     */
    public function redirectTo(): string
    {
        return '';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(User $user, array $input): Wedding
    {
        $serviceId = $input['service_id'] ?? $input['service'] ?? null;
        $service = Service::findOrFail(is_scalar($serviceId) ? (int) $serviceId : 0);

        Gate::forUser($user)->authorize('create', [Wedding::class, $service]);

        $wedding = $this->transaction(fn (): Wedding => Wedding::create($this->draftDefaults($service)));

        CreatedWedding::dispatch($user, $wedding);
        $this->messages = ['success' => 'Die neue Trauung wurde angelegt.'];

        return $wedding;
    }
}
