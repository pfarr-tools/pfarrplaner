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
use App\Models\People\User;
use App\Models\Service;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Übernimmt eine offene Predigeranfrage HTTP-unabhängig und atomar.
 */
class ClaimPredicant
{
    use RunsInTransaction;

    /**
     * Weist den Akteur als Prediger:in ein und schließt die Anfrage.
     *
     * @throws AuthorizationException Wenn Rolle oder Gemeindesichtbarkeit fehlen.
     * @throws ValidationException Wenn die Anfrage nicht mehr offen ist.
     */
    public function claim(User $actor, Service $service): Service
    {
        if (! $actor->hasAnyRole([
            'Prädikant:in',
            'Gottesdienstbearbeiter:in',
            'Pfarrer:in',
        ])) {
            throw new AuthorizationException('Keine Berechtigung zur Übernahme von Predigerdiensten.');
        }
        $visible = Service::query()
            ->inCities($actor->visibleCities()->pluck('cities.id'))
            ->whereKey($service->id)
            ->exists();
        if (! $visible) {
            throw new AuthorizationException('Gottesdienst liegt außerhalb der sichtbaren Gemeinden.');
        }

        $claimed = $this->transaction(function () use ($service, $actor): ?Service {
            $locked = Service::query()->lockForUpdate()->find($service->id);
            if (! $locked instanceof Service) {
                return null;
            }
            if (! ($locked->date?->isToday() === true || $locked->date?->isFuture() === true)
                || ! ($locked->need_predicant === true && ! $locked->pastors()->exists())) {
                throw ValidationException::withMessages([
                    'service' => 'Die Predigeranfrage ist nicht mehr offen.',
                ]);
            }
            $locked->pastors()->attach($actor->id, ['category' => 'P']);
            $locked->update(['need_predicant' => false]);

            return $locked->refresh();
        });
        if (! $claimed instanceof Service) {
            throw (new ModelNotFoundException)->setModel(Service::class, [$service->id]);
        }

        return $claimed;
    }
}
