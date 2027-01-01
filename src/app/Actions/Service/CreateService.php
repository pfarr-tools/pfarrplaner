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
use App\Events\ServiceCreated;
use App\Models\People\User;
use App\Models\Service;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Legt einen Gottesdienst HTTP-unabhängig und autorisiert an.
 */
class CreateService
{
    use RunsInTransaction;

    /**
     * Erstellt einen Gottesdienst mit stabilem Slug.
     *
     * @param  array<string, mixed>  $attributes  Vorbereitete Modellattribute.
     *
     * @throws AuthorizationException Wenn der Akteur kein Gottesdienst anlegen darf.
     */
    public function create(User $actor, array $attributes): Service
    {
        Gate::forUser($actor)->authorize('create', Service::class);

        $service = $this->transaction(static function () use ($attributes): Service {
            $service = Service::create($attributes);
            $service->update(['slug' => $service->createSlug()]);

            return $service->refresh();
        });
        ServiceCreated::dispatch($service);

        return $service;
    }
}
