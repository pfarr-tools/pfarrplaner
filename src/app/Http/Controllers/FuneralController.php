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

use App\Contracts\Funeral\CreatesFunerals;
use App\Documents\PDF;
use App\Liturgy\PronounSets\PronounSets;
use App\Mail\FuneralPoolmasterAssignment;
use App\Models\Attachment;
use App\Models\Leave\Poolmaster;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Rites\Funeral;
use App\Models\Service;
use App\Services\FuneralAvailabilityService;
use App\Traits\HandlesAttachmentsTrait;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Verwaltet Bestattungen über die generische CRUD-Basis.
 *
 * Bietet zusätzlich einen Assistenten mit Auswahl von Gemeinde, Kirchort,
 * sichtbaren Personen und aktuell verwalteten Pools sowie die Exporte.
 *
 * @extends AbstractCRUDController<Funeral>
 */
class FuneralController extends AbstractCRUDController
{
    use HandlesAttachmentsTrait;

    protected string $modelClass = Funeral::class;

    /**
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
        Gate::authorize('create', [Funeral::class, $service]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        /** @var array<string, mixed> $input */
        $input = $request->all();
        /** @var CreatesFunerals $creator */
        $creator = app($this->module()->contract('create'));
        $funeral = $creator->create($user, $input);

        return redirect()->route('funerals.edit', $funeral->id);
    }

    /**
     * Leitet von einem Gottesdienst zur Anlage einer Bestattung weiter.
     *
     * Geprüft wird die Create-Berechtigung für Bestattungen im Kontext des
     * übergebenen Gottesdienstes.
     *
     * @param  Service  $service  Gottesdienst, für den die Bestattung angelegt wird.
     * @return RedirectResponse Weiterleitung zum Anlageformular.
     *
     * @throws AuthorizationException Bei fehlender Berechtigung.
     */
    public function add(Service $service): RedirectResponse
    {
        Gate::authorize('create', [Funeral::class, $service]);

        return redirect()->route('funerals.create', ['service' => $service->id]);
    }

    /**
     * Zeigt den Assistenten zum Anlegen einer Bestattung.
     *
     * Bereitgestellt werden die beschreibbaren Gemeinden, Kirchorte, sichtbare
     * Personen und die vom angemeldeten Benutzer aktuell verwalteten Pools.
     *
     * @param  Request  $request  Aktuelle Anfrage.
     * @return \Inertia\Response Inertia-Antwort mit den Auswahllisten.
     */
    public function wizard(Request $request)
    {
        Gate::authorize('create', Funeral::class);
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $cities = $this->getWritableFuneralCities($user);
        $locations = Location::inCities($cities->pluck('id'))->get();
        $people = User::visibleFor($user)->get();

        return Inertia::render('Rites/FuneralWizard', compact('cities', 'locations', 'people'));
    }

    /**
     * Speichert die Eingaben des Bestattungs-Assistenten.
     *
     * Die Daten werden validiert und die Bestattung über die Creating-Action
     * des Modells angelegt; anschließend wird zum Bearbeitungsformular
     * weitergeleitet.
     *
     * @param  Request  $request  Anfrage mit den Feldern des Assistenten.
     * @return RedirectResponse Weiterleitung zur neuen Bestattung.
     *
     * @throws AuthorizationException Bei fehlender Anlageberechtigung.
     */
    public function wizardSave(Request $request): RedirectResponse
    {
        Gate::authorize('create', Funeral::class);
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        /**
         * @var array{
         *     date: string,
         *     city: int|string,
         *     location: int|string,
         *     name: string,
         *     pastor: array<int, int|string|array{id: int|string}|null>|int|string|null
         * } $data
         */
        $data = $request->validate(
            [
                'date' => 'required|date',
                'city' => 'required|exists:cities,id',
                'location' => 'required',
                'name' => 'required|string',
                'pastor' => 'nullable',
            ]
        );
        if (is_numeric($data['location'])) {
            $request->validate(['location' => 'exists:locations,id']);
        }
        $date = Carbon::parse($data['date'], 'Europe/Berlin')->setTimezone('UTC');

        $city = City::query()->whereKey($data['city'])->firstOrFail();
        abort_unless($this->getWritableFuneralCities($user)->pluck('id')->contains($city->id), 403);
        $poolmasterAssignment = $request->input('_poolmaster_assignment');
        $assignedPastor = null;
        $assignmentConflict = false;
        if (is_array($poolmasterAssignment)) {
            $assignment = validator($poolmasterAssignment, [
                'poolmaster_id' => 'required|integer|exists:poolmasters,id',
                'assigned_user_id' => 'required|integer|exists:users,id',
            ])->validate();
            $poolmaster = Poolmaster::query()->with('pool.cities')->whereKey($assignment['poolmaster_id'])->firstOrFail();
            $assignedPastor = User::query()->whereKey($assignment['assigned_user_id'])->firstOrFail();
            /** @var list<int|string|array{id: int|string}|null>|int|string|null $pastorInput */
            $pastorInput = $data['pastor'];
            $pastors = is_array($pastorInput) ? $pastorInput : [$pastorInput];
            $pastorIds = [];
            foreach ($pastors as $pastor) {
                $id = is_array($pastor) ? ($pastor['id'] ?? null) : $pastor;
                if ((is_int($id) || is_string($id)) && is_numeric($id)) {
                    $pastorIds[] = (int) $id;
                }
            }
            $today = now('Europe/Berlin')->toDateString();
            $serviceDate = $date->copy()->setTimezone('Europe/Berlin')->toDateString();
            $poolmasterDateRange = $poolmaster->start->toDateString() <= $serviceDate
                && ($poolmaster->end->toDateString() >= $serviceDate
                    || in_array($serviceDate, app(FuneralAvailabilityService::class)->selectableDatesAfter($poolmaster->end), true));
            abort_unless(
                $poolmaster->user_id === $user->id
                && $poolmaster->start->toDateString() <= $today
                && $poolmaster->end->toDateString() >= $today
                && $poolmaster->pool !== null
                && $poolmaster->pool->cities->contains('id', $city->id)
                && $poolmaster->pool->poolmasters()->whereKey($assignedPastor->id)->exists()
                && $poolmasterDateRange
                && in_array($assignedPastor->id, $pastorIds, true),
                422,
            );
            $availability = app(FuneralAvailabilityService::class)->availabilityForUsers(
                new Collection([$assignedPastor]),
                $serviceDate,
            )[0] ?? null;
            $assignmentConflict = ! ($availability['available'] ?? false);
        }

        $location = $specialLocation = null;
        if ((! is_numeric($data['location'])) || (Location::find($data['location']) === null)) {
            $specialLocation = $data['location'];
            $data['location'] = 0;
            $time = $date->format('H:i');
            $ccLocation = $request->input('cc_location') ?: '';
        } else {
            if ($data['location'] !== 0) {
                $location = Location::find((int) $data['location']);
                abort_unless($location instanceof Location, 404);
                $time = $date->format('H:i');
                $ccLocationInput = $request->input('cc_location');
                $cc = $request->input('cc');
                $ccLocation = (bool) $ccLocationInput ? $ccLocationInput : ((bool) $cc ? $location->cc_default_location : '');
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

        $funeral = Funeral::create(
            [
                'service_id' => $service->id,
                'buried_name' => $data['name'],
            ]
        );
        if ($assignedPastor !== null) {
            Mail::to($assignedPastor)->queue(new FuneralPoolmasterAssignment(
                $service,
                $assignedPastor,
                $user->fullName(),
            ));
        }

        $redirect = redirect()->route('funerals.edit', $funeral->id);

        return $assignmentConflict
            ? $redirect->with('message', 'Die Verfügbarkeit hat sich geändert. Die manuelle Einteilung wurde gespeichert.')
                ->with('type', 'warning')
            : $redirect;
    }

    /**
     * @param  Funeral|null  $funeral
     */
    protected function getResourcesForEditor(Request $request, $funeral = null): array
    {
        if ($funeral?->service !== null) {
            $funeral->service->setAppends(['pastors', 'locationText', 'timeText']);
        }
        $pronounSets = PronounSets::toArray();

        return compact('pronounSets');
    }

    /**
     * Create a pdf form with funeral data
     */
    public function pdfForm(Funeral $funeral): BinaryFileResponse
    {
        Gate::authorize('update', $funeral);
        $funeral->load('service');
        $service = $funeral->service;
        abort_unless($service !== null && $service->date !== null, 404);
        $service->load('location', 'city');
        $date = $service->date;
        abort_unless($date !== null, 404);
        /** @var string $buriedName */
        $buriedName = $funeral->buried_name;
        $filename = $date->format('Ymd').' '.$buriedName.' KRA.pdf';

        return PDF::fromView('funerals.pdf.form', compact('funeral'))
            ->format('A5')
            ->margins(10, 10, 10, 10)
            ->download($filename);
    }

    /**
     * @return false|string
     */
    public function done(Funeral $funeral)
    {
        Gate::authorize('update', $funeral);
        $funeral->done = true;
        $funeral->save();

        return json_encode(true);
    }

    /**
     * @return Application|ResponseFactory|Response
     */
    public function appointmentIcal(Funeral $funeral)
    {
        Gate::authorize('update', $funeral);
        $service = Service::find($funeral->service_id);
        $raw = View::make('funerals.appointment.ical', compact('funeral', 'service'))->render();
        $raw = str_replace(
            "\r\n\r\n",
            "\r\n",
            str_replace('@@@@', "\r\n", str_replace("\n", "\r\n", str_replace("\r\n", '@@@@', $raw)))
        );

        return response($raw, 200)
            ->header('Cache-Control', 'must-revalidate, post-check=0, pre-check=0')
            ->header('Expires', '0')
            ->header('Content-Type', 'text/calendar')
            ->header('Content-Disposition', 'inline; filename=Trauergespraech-'.$funeral->id.'.ics');
    }

    /**
     * @return JsonResponse
     */
    public function attach(Request $request, Funeral $funeral)
    {
        Gate::authorize('update', $funeral);
        $this->handleAttachments($request, $funeral);
        $funeral->refresh();

        return response()->json($funeral->attachments);
    }

    /**
     * @return JsonResponse
     *
     * @throws \Exception
     */
    public function detach(Request $request, Funeral $funeral, Attachment $attachment)
    {
        Gate::authorize('update', $funeral);
        $attachment = $funeral->attachments()->findOrFail($attachment->id);
        $file = $attachment->file;
        $funeral->attachments()->where('id', $attachment->id)->delete();
        Storage::delete($file);
        $attachment->delete();
        $funeral->refresh();

        return response()->json($funeral->attachments);
    }

    /**
     * @return Collection<int, City> Cities the user may create funerals for.
     */
    protected function getWritableFuneralCities(User $user): Collection
    {
        $cities = $user->writableCities;
        $mastered = Poolmaster::with(['pool.cities'])
            ->where('user_id', $user->id)
            ->where('start', '<=', now()->startOfDay())
            ->where('end', '>=', now()->endOfDay())
            ->get();
        foreach ($mastered as $poolmaster) {
            $pool = $poolmaster->pool;
            if ($pool === null) {
                continue;
            }
            foreach ($pool->cities as $city) {
                $cities->push($city);
            }
        }

        return $cities->unique('id')->values();
    }

    /**
     * Leitet nach Änderungen an Kasualien zum Riten-Reiter des Gottesdienstes.
     */
    protected function redirectAfterAction(string $verb, mixed $result = null, ?Model $model = null): string
    {
        $record = $result instanceof Funeral ? $result : ($model instanceof Funeral ? $model : null);
        if ($record !== null && $record->service !== null) {
            return $this->serviceRitesUrl($record->service);
        }

        return parent::redirectAfterAction($verb, $result, $model);
    }
}
