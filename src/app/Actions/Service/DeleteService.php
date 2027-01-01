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

namespace App\Actions\Service;

use App\Actions\Concerns\RunsInTransaction;
use App\Events\ServiceBeforeDelete;
use App\Models\People\User;
use App\Models\Service;
use App\Publications\LegacyAdConfigBridge;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht einen Gottesdienst HTTP-unabhängig und autorisiert.
 */
class DeleteService
{
    use RunsInTransaction;

    /**
     * Verschiebt einen Gottesdienst in den Papierkorb.
     *
     * @throws AuthorizationException Wenn der Akteur den Gottesdienst nicht löschen darf.
     */
    public function delete(User $actor, Service $service): void
    {
        Gate::forUser($actor)->authorize('delete', $service);
        event(new ServiceBeforeDelete($service));
        app(LegacyAdConfigBridge::class)->withdrawForService($service);
        $this->transaction(static fn (): ?bool => $service->delete());
    }
}
