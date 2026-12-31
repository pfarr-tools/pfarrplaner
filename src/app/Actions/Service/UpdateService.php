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

use App\Events\ServiceBeforeUpdate;
use App\Events\ServiceRealtimeChanged;
use App\Events\ServiceUpdated;
use App\Models\Leave\Poolmaster;
use App\Models\People\User;
use App\Models\Service;
use App\Models\ServiceGroup;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Aktualisiert einen Gottesdienst unabhängig vom HTTP-Einstiegspunkt.
 *
 * Die Aktion autorisiert den explizit übergebenen Akteur, schreibt Attribute
 * und Beziehungen in einer Transaktion und löst Domänenereignisse erst nach
 * erfolgreichem Commit aus. HTTP-spezifische Bestandteile wie Dateiuploads
 * oder Weiterleitungen bleiben in den Controllern.
 */
class UpdateService
{
    /**
     * Führt die Aktualisierung aus.
     *
     * @throws AuthorizationException Wenn der Akteur nicht ändern darf.
     */
    public function update(User $actor, Service $service, UpdateServiceData $data): UpdateServiceResult
    {
        Gate::forUser($actor)->authorize('update', $service);

        $service->trackChanges();
        $originalParticipants = $service->participants;
        $validatedData = $data->attributes;

        event(new ServiceBeforeUpdate($service, $validatedData));

        /** @var array{service: Service, changed: bool, newPoolmasterUser: User|null, poolmaster: Poolmaster|null, assignmentConflict: bool} $state */
        $state = $this->transaction(function () use ($actor, $service, $data, $validatedData, $originalParticipants): array {
            $service->fill($validatedData);
            $service->slug = $service->createSlug();
            $service->setDefaultOfferingValues();

            if ($data->participants !== null || $data->ministries !== null) {
                $service->associateParticipantsFromInput($data->participants ?? [], $data->ministries ?? []);
            }
            $service->checkIfPredicantNeeded();
            $poolmasterAssignment = $data->poolmasterAssignment;

            if ($data->tags !== null) {
                $service->tags()->sync($data->tags);
            }
            if ($data->serviceGroups !== null) {
                $service->serviceGroups()->sync(ServiceGroup::createIfMissing($data->serviceGroups));
            }
            if ($data->relatedCities !== null) {
                $service->syncRelatedCitiesFromIds($data->relatedCities, $actor);
            }
            if ($data->adConfigs !== null) {
                $service->syncAdConfigsFromData($actor, $data->adConfigs);
            }

            $service->save();

            $changed = $service->isChanged();
            if ($changed) {
                $service->storeDiff();
            }

            $newPoolmasterUser = null;
            $poolmaster = null;
            if ($changed && $poolmasterAssignment !== null) {
                $poolmaster = $poolmasterAssignment['poolmaster'];
                if (! $originalParticipants->contains('id', $poolmasterAssignment['user']->id)) {
                    $newPoolmasterUser = $poolmasterAssignment['user'];
                }
            }
            $service->refresh();

            return [
                'service' => $service,
                'changed' => $changed,
                'newPoolmasterUser' => $newPoolmasterUser,
                'poolmaster' => $poolmaster,
                'assignmentConflict' => $newPoolmasterUser !== null
                    && $poolmasterAssignment !== null
                    && ! $poolmasterAssignment['available'],
            ];
        });

        if ($state['changed']) {
            ServiceUpdated::dispatch(
                $state['service'],
                $originalParticipants,
                $state['newPoolmasterUser'] !== null ? [(int) $state['newPoolmasterUser']->id] : [],
            );
        } elseif ($data->participants !== null) {
            ServiceRealtimeChanged::dispatch('updated', $state['service']);
        }

        return new UpdateServiceResult(
            service: $state['service'],
            changed: $state['changed'],
            newPoolmasterUser: $state['newPoolmasterUser'],
            poolmaster: $state['poolmaster'],
            assignmentConflict: $state['assignmentConflict'],
        );
    }

    /**
     * Führt eine Datenbanktransaktion so aus, dass geprüfte Fachausnahmen aus dem Rumpf weitergegeben werden.
     *
     * @template T
     *
     * @param-immediately-invoked-callable $callback Transaktionsrumpf.
     *
     * @param  Closure(): T  $callback  Callback, der innerhalb der Transaktion läuft.
     * @return T Rückgabewert des Callbacks.
     */
    private function transaction(Closure $callback): mixed
    {
        return DB::transaction($callback);
    }
}
