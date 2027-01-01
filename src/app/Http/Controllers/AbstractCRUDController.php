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
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace App\Http\Controllers;

use App\Actions\AbstractAction;
use App\Actions\AbstractCreateAction;
use App\Actions\AbstractDeleteAction;
use App\Actions\AbstractUpdateAction;
use App\Architecture\ModuleDefinition;
use App\Architecture\ModuleRegistry;
use App\Models\People\User;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Throwable;

/**
 * Provides shared CRUD actions and response handling for one model type.
 *
 * @template TModel of Model
 */
class AbstractCRUDController extends Controller
{
    /** @var class-string<TModel> Concrete model handled by this controller. */
    protected string $modelClass;

    /**
     * Liefert den explizit deklarierten Eingabeschlüssel des Moduls.
     */
    protected function modelName(): string
    {
        return $this->module()->inputKey;
    }

    /**
     * Liefert die explizite Moduldefinition des Controllers.
     */
    protected function module(): ModuleDefinition
    {
        return app(ModuleRegistry::class)->definitionFor($this->modelClass);
    }

    /**
     * Prepare the collection of models for the index view.
     *
     * @return Collection<int, TModel> Models with the configured relationships.
     */
    protected function getModelsForIndex(): Collection
    {
        return ($this->modelClass)::with($this->module()->relationsIndex)->get();
    }

    /**
     * Add authorization flags and editor routes to each model in place.
     *
     * @param  Collection<int, TModel>  $collection  Models to decorate for the index.
     * @return Collection<int, TModel> The decorated models with their existing keys.
     */
    protected function addRightsToModelCollection(Collection $collection): Collection
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $editRouteName = $this->module()->routeName('web', 'edit');
        $destroyRouteName = $this->module()->routeName('web', 'destroy');

        return $collection->map(function (Model $item) use ($user, $editRouteName, $destroyRouteName) {
            $key = $item->getKey();
            $item['canEdit'] = $user->can('update', $item);
            $item['editRoute'] = $item['canEdit'] ? route($editRouteName, $key) : null;
            $item['canDelete'] = $user->can('delete', $item);
            $item['deleteRoute'] = $item['canDelete'] ? route($destroyRouteName, $key) : null;

            return $item;
        });
    }

    /**
     * Get a single model instance, optionally with relations
     *
     * @param  mixed  $modelId
     * @param  list<string>  $relations  Relationships to eager load.
     * @return TModel The requested model.
     */
    protected function getSingleModel(Request $request, $modelId = null, $relations = []): Model
    {
        if (! (bool) ($id = $modelId)) {
            if (! $request->has($this->modelName())) {
                abort(404);
            }
            $id = $request->input($this->modelName());
        }

        return ($this->modelClass)::with($relations)->whereKey($id)->firstOrFail();
    }

    /**
     * Leitet nach einer fachlichen Aktion weiter und setzt die Flash-Meldung.
     *
     * Die Aktion selbst kennt weder Routen noch HTTP-Antworten; die konkrete
     * Zielroute und die Meldung werden ausschließlich in der HTTP-Schicht
     * bestimmt.
     *
     * @param  AbstractAction  $action  Ausgeführte fachliche Aktion.
     * @param  mixed  $result  Fachliches Ergebnis der Aktion.
     * @param  Model|null  $model  Betroffenes Modell, auch nach einem Löschvorgang.
     * @return RedirectResponse|JsonResponse
     */
    protected function returnResult($action, $result = null, $model = null)
    {
        $verb = $this->actionVerb($action);

        return redirect($this->redirectAfterAction($verb, $result, $model))
            ->with($this->actionMessages($verb, $result, $model));
    }

    /**
     * Ermittelt das fachliche Verb einer Aktion.
     */
    protected function actionVerb(AbstractAction $action): string
    {
        return match (true) {
            $action instanceof AbstractCreateAction => 'create',
            $action instanceof AbstractUpdateAction => 'update',
            $action instanceof AbstractDeleteAction => 'delete',
            default => 'update',
        };
    }

    /**
     * Bestimmt die Weiterleitung nach einer erfolgreichen Aktion.
     */
    protected function redirectAfterAction(string $verb, mixed $result = null, ?Model $model = null): string
    {
        $routeName = $this->module()->routeNameOrNull('web', 'index');

        return $routeName !== null ? route($routeName) : url('/');
    }

    /**
     * Bestimmt die Flash-Meldung für eine Aktion.
     *
     * @return array<string, string>
     */
    protected function actionMessages(string $verb, mixed $result = null, ?Model $model = null): array
    {
        return ['success' => match ($verb) {
            'create' => $this->createdMessage($result),
            'delete' => 'Der Datensatz wurde gelöscht.',
            default => 'Die Änderungen wurden gespeichert.',
        }];
    }

    /**
     * Bestimmt die Erfolgsmeldung nach dem Anlegen eines Datensatzes.
     */
    protected function createdMessage(mixed $result): string
    {
        return 'Der Datensatz wurde gespeichert.';
    }

    /**
     * Erzeugt die Gottesdienst-URL für den Riten-Reiter.
     */
    protected function serviceRitesUrl(?Service $service): string
    {
        if ($service === null) {
            return route('home');
        }
        $slug = $service->slug ?: $service->createSlug();

        return route('service.edit', ['service' => $slug, 'tab' => 'rites']);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Inertia\Response|JsonResponse|Collection<int, TModel> Web page or API representation.
     */
    public function index(Request $request)
    {
        Gate::authorize('index', $this->modelClass);
        $records = $this->addRightsToModelCollection($this->getModelsForIndex());

        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return Inertia::render($this->module()->requireVuePath('index'), [
            $this->module()->pluralKey => $records,
            'canCreate' => $user->can('create', $this->modelClass),
        ]);
    }

    /**
     * Get additional resources needed to display the editor component.
     *
     * @param  TModel|null  $model  Existing model, or null when creating one.
     * @return array<string, mixed> Named Inertia props for the editor.
     */
    protected function getResourcesForEditor(Request $request, $model = null): array
    {
        return [];
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Inertia\Response|RedirectResponse Editor page or redirect to a newly created record.
     */
    public function create(Request $request)
    {
        Gate::authorize('create', $this->modelClass);
        $data = $this->getResourcesForEditor($request);
        $newModel = app(ModuleRegistry::class)->newEmptyModel($this->modelClass);
        $newModel->fill($this->preFillNewModel($request));
        $data[$this->module()->propKey] = $newModel;
        if ($request->has('tab')) {
            $data['tab'] = $request->input('tab');
        }

        return Inertia::render($this->module()->requireVuePath('editor'), $data);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return RedirectResponse|JsonResponse
     */
    public function store(Request $request)
    {
        $contract = $this->module()->contract('create');
        if ($contract === null) {
            abort(500);
        }
        $creator = app($contract);
        if (! $creator instanceof AbstractAction) {
            abort(500);
        }
        $result = $this->executeAction($creator, 'create', $request->user(), $request->all());
        $model = $result instanceof Model ? $result : null;

        return $this->returnResult($creator, $result, $model);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int|string  $modelId  Route identifier of the model to edit.
     * @return \Inertia\Response
     */
    public function edit(Request $request, int|string $modelId)
    {
        $model = $this->getSingleModel($request, $modelId, $this->module()->relationsEditor);
        Gate::authorize('update', $model);
        $data = $this->getResourcesForEditor($request, $model);
        if ($request->has('tab')) {
            $data['tab'] = $request->input('tab');
        }

        return Inertia::render($this->module()->requireVuePath('editor'),
            array_merge([$this->module()->propKey => $model], $data)
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int|string  $modelId  Route identifier of the model to update.
     * @return Response|JsonResponse|RedirectResponse
     */
    public function update(Request $request, int|string $modelId)
    {
        $model = $this->getSingleModel($request, $modelId);
        $originalModel = clone $model;
        $baseUpdatedAt = $request->input('_base_updated_at');
        $currentUpdatedAt = $this->updatedAtValue($model);
        if (is_string($baseUpdatedAt) && $baseUpdatedAt !== '' && $currentUpdatedAt !== null) {
            try {
                $base = Carbon::parse($baseUpdatedAt);
            } catch (Throwable) {
                abort(422, 'Ungültiger Konfliktzeitpunkt.');
            }
            if ($currentUpdatedAt->gt($base)) {
                return response()->json([
                    'saved' => false,
                    'conflict' => true,
                    'updated_at' => $currentUpdatedAt->toIso8601String(),
                    'message' => 'Der Datensatz wurde zwischenzeitlich geändert.',
                ], 409);
            }
        }
        $updateContract = $this->module()->contract('update');
        if ($updateContract === null) {
            abort(500);
        }
        $updater = app($updateContract);
        if (! $updater instanceof AbstractAction) {
            abort(500);
        }
        $result = $this->executeAction($updater, 'update', $request->user(), $model, $request->all());

        if ($request->boolean('_autosave')) {
            $payload = ['saved' => true];
            if (is_string($baseUpdatedAt) && $baseUpdatedAt !== '' && $result instanceof Model) {
                $payload['updated_at'] = $this->updatedAtValue($result, true)?->toIso8601String();
            }

            return response()->json($payload);
        }

        return $this->returnResult($updater, $result, $originalModel);
    }

    /**
     * Liest den Änderungszeitpunkt eines Modells typisiert aus.
     */
    private function updatedAtValue(Model $model, bool $refresh = false): ?Carbon
    {
        if ($refresh) {
            $model->refresh();
        }
        $value = $model->getAttribute('updated_at');
        if ($value instanceof Carbon) {
            return $value;
        }
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }
        if (is_string($value) && $value !== '') {
            try {
                return Carbon::parse($value);
            } catch (Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int|string  $modelId  Route identifier of the model to remove.
     * @return \Symfony\Component\HttpFoundation\Response Redirect or API deletion response.
     */
    public function destroy(Request $request, int|string $modelId)
    {
        $model = $this->getSingleModel($request, $modelId);
        $deleteContract = $this->module()->contract('delete');
        if ($deleteContract === null) {
            abort(500);
        }
        $deleter = app($deleteContract);
        if (! $deleter instanceof AbstractAction) {
            abort(500);
        }
        $result = $this->executeAction($deleter, 'delete', $request->user(), $model);

        return $this->returnResult($deleter, $result, $model);
    }

    /**
     * Führt eine Aktion des Modulvertrags mit dem angegebenen Verb aus.
     *
     * @param  AbstractAction  $action  Aufgelöste Aktion.
     * @param  string  $method  Aufzurufende Aktionsmethode.
     * @param  mixed  ...$arguments  Argumente der Aktionsmethode.
     * @return mixed Rückgabe der fachlichen Aktion.
     */
    private function executeAction(AbstractAction $action, string $method, mixed ...$arguments): mixed
    {
        if (! method_exists($action, $method)) {
            abort(500);
        }
        /** @var callable $callable */
        $callable = [$action, $method];

        return call_user_func_array($callable, $arguments);
    }

    /**
     * Get request-derived defaults for a new model.
     *
     * @return array<string, mixed> Attribute values supplied to Model::fill().
     */
    protected function preFillNewModel(Request $request): array
    {
        return [];
    }
}
