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

use App\Contracts\Wedding\CreatesWeddings;
use App\Liturgy\PronounSets\PronounSets;
use App\Models\Attachment;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Rites\Wedding;
use App\Models\Service;
use App\Traits\HandlesAttachmentsTrait;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Verwaltet Trauungen über die generische CRUD-Basis.
 *
 * Bietet zusätzlich einen Assistenten zur Auswahl von Gemeinde, Kirchort,
 * Ehepaar und Seelsorge sowie die zugehörigen Exporte.
 *
 * @extends AbstractCRUDController<Wedding>
 */
class WeddingController extends AbstractCRUDController
{
    use HandlesAttachmentsTrait;

    protected string $modelClass = Wedding::class;

    /**
     * Erfordert einen angemeldeten Benutzer für alle Endpunkte.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): RedirectResponse
    {
        $service = Service::findOrFail($request->input('service') ?: $request->input('service_id'));
        Gate::authorize('create', [Wedding::class, $service]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        /** @var array<string, mixed> $input */
        $input = $request->all();
        /** @var CreatesWeddings $creator */
        $creator = app($this->module()->contract('create'));
        $wedding = $creator->create($user, $input);

        return redirect()->route('weddings.edit', $wedding->id);
    }

    /**
     * Leitet von einem Gottesdienst zur Anlage einer Trauung weiter.
     *
     * Geprüft wird die Create-Berechtigung für Trauungen im Kontext des
     * übergebenen Gottesdienstes.
     *
     * @param  Service  $service  Gottesdienst, für den die Trauung angelegt wird.
     * @return RedirectResponse Weiterleitung zum Anlageformular.
     *
     * @throws AuthorizationException Bei fehlender Berechtigung.
     */
    public function add(Service $service): RedirectResponse
    {
        Gate::authorize('create', [Wedding::class, $service]);

        return redirect()->route('weddings.create', ['service' => $service->id]);
    }

    /**
     * @param  Wedding|null  $wedding
     */
    protected function getResourcesForEditor(Request $request, $wedding = null): array
    {
        if ($wedding?->service !== null) {
            $wedding->service->setAppends(['pastors', 'locationText', 'timeText']);
        }
        $pronounSets = PronounSets::toArray();

        return compact('pronounSets');
    }

    /**
     * Wedding wizard, step 1: select city and date
     *
     * @return Response
     */
    public function wizard(Request $request)
    {
        Gate::authorize('create', Wedding::class);
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $cities = $user->writableCities;
        $locations = Location::inCities($cities->pluck('id'))->get();
        $people = User::visibleFor($user)->get();

        return Inertia::render('Rites/WeddingWizard', compact('cities', 'locations', 'people', 'user'));
    }

    /**
     * Speichert die Eingaben des Trauungs-Assistenten.
     *
     * Die Angaben zu Datum, Gemeinde, Kirchort, Ehepaar und Seelsorge werden
     * validiert und die Trauung über die Creating-Action angelegt. Danach
     * folgt die Weiterleitung zum Bearbeitungsformular.
     *
     * @param  Request  $request  Anfrage mit den Feldern des Assistenten.
     * @return RedirectResponse Weiterleitung zur neuen Trauung.
     *
     * @throws AuthorizationException Bei fehlender Anlageberechtigung.
     */
    public function wizardSave(Request $request): RedirectResponse
    {
        Gate::authorize('create', Wedding::class);
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        /**
         * @var array{
         *     date: string,
         *     city: int|string,
         *     location: int|string,
         *     spouse1_name: string,
         *     spouse2_name: string,
         *     pastor: array<int, int|string|array{id: int|string}|null>|int|string|null
         * } $data
         */
        $data = $request->validate(
            [
                'date' => 'required|date_format:d.m.Y H:i',
                'city' => 'required|exists:cities,id',
                'location' => 'required',
                'spouse1_name' => 'required|string',
                'spouse2_name' => 'required|string',
                'pastor' => 'nullable',
            ]
        );

        if (is_numeric($data['location'])) {
            $request->validate(['location' => 'exists:locations,id']);
        }
        $date = Carbon::createFromFormat('d.m.Y H:i', $data['date'], 'Europe/Berlin');
        abort_unless($date !== null, 422);
        $date = $date->setTimezone('UTC');

        $city = City::query()->whereKey($data['city'])->firstOrFail();
        abort_unless($user->writableCities->pluck('id')->contains($city->id), 403);

        $location = $specialLocation = null;
        if ((! is_numeric($data['location'])) || (Location::find($data['location']) === null)) {
            $specialLocation = $data['location'];
            $data['location'] = 0;
            $time = $date->format('H:i');
            $ccLocation = $request->input('cc_location') ?: '';
        } else {
            if ((bool) $data['location']) {
                $location = Location::query()->whereKey($data['location'])->firstOrFail();
                $time = $date->format('H:i');
                $ccLocation = $request->input('cc_location') ?: ((bool) $request->input(
                    'cc'
                ) ? $location->cc_default_location : '');
            } else {
                $time = $date->format('H:i');
                $ccLocation = $request->input('cc_location') ?: '';
            }
        }

        $service = Service::create(
            [
                'date' => $date,
                'location_id' => ($location !== null ? $location->id : null),
                'special_location' => $specialLocation ?? null,
                'city_id' => $city->id,
                'others' => '',
                'description' => '',
                'need_predicant' => 0,
                'baptism' => 0,
                'eucharist' => 0,
                'offerings_counter1' => '',
                'offerings_counter2' => '',
                'offering_goal' => '',
                'offering_description' => '',
                'offering_type' => '',
                'cc' => 0,
                'cc_location' => '',
                'cc_lesson' => '',
                'cc_staff' => '',
                'wtc_category' => 'WG',
            ]
        );
        $service->update(['slug' => $service->createSlug()]);
        if (! is_array($data['pastor'])) {
            if ($user->hasRole('Pfarrer:in')) {
                $service->pastors()->sync([$user->id => ['category' => 'P']]);
            }
        } else {
            $sync = [];
            foreach ($data['pastor'] as $person) {
                if (is_array($person)) {
                    $sync[$person['id']] = ['category' => 'P'];
                } elseif (is_int($person) || is_string($person)) {
                    $sync[$person] = ['category' => 'P'];
                }
            }
            $service->pastors()->sync($sync);
        }

        $wedding = Wedding::create(
            [
                'service_id' => $service->id,
                'spouse1_name' => $data['spouse1_name'],
                'spouse2_name' => $data['spouse2_name'],
                'spouse1_birth_name' => '',
                'spouse2_birth_name' => '',
                'spouse1_email' => '',
                'spouse2_email' => '',
                'spouse1_phone' => '',
                'spouse2_phone' => '',
                'text' => '',
                'registered' => 0,
                'signed' => 0,
                'docs_ready' => 0,
                'docs_where' => '',
                'registration_document' => '',
            ]
        );

        return redirect()->route('weddings.edit', $wedding->id);

    }

    /**
     * @return false|string
     */
    public function done(Wedding $wedding)
    {
        Gate::authorize('update', $wedding);
        $wedding->done = true;
        $wedding->save();

        return json_encode(true);
    }

    /**
     * @return JsonResponse
     */
    public function attach(Request $request, Wedding $wedding)
    {
        Gate::authorize('update', $wedding);
        $this->handleAttachments($request, $wedding);
        $wedding->refresh();

        return response()->json($wedding->attachments);
    }

    /**
     * @return JsonResponse
     *
     * @throws \Exception
     */
    public function detach(Request $request, Wedding $wedding, Attachment $attachment)
    {
        Gate::authorize('update', $wedding);
        $attachment = $wedding->attachments()->findOrFail($attachment->id);
        $file = $attachment->file;
        $wedding->attachments()->where('id', $attachment->id)->delete();
        Storage::delete($file);
        $attachment->delete();
        $wedding->refresh();

        return response()->json($wedding->attachments);
    }

    /**
     * Leitet nach Änderungen an Kasualien zum Riten-Reiter des Gottesdienstes.
     */
    protected function redirectAfterAction(string $verb, mixed $result = null, ?Model $model = null): string
    {
        $record = $result instanceof Wedding ? $result : ($model instanceof Wedding ? $model : null);
        if ($record !== null && $record->service !== null) {
            return $this->serviceRitesUrl($record->service);
        }

        return parent::redirectAfterAction($verb, $result, $model);
    }
}
