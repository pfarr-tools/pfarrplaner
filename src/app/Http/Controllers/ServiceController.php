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

use App\Actions\Concerns\RunsInTransaction;
use App\Actions\Service\CreateService as CreateServiceAction;
use App\Actions\Service\DeleteService as DeleteServiceAction;
use App\Actions\Service\UpdateService as UpdateServiceAction;
use App\Actions\Service\UpdateServiceData;
use App\Calendars\LocalEventCalendars\LocalEventCalendarFactory;
use App\Http\Requests\ServiceRequest;
use App\Integrations\KonfiApp\KonfiAppIntegration;
use App\Liturgy\LiturgySheets\LiturgySheets;
use App\Mail\FuneralPoolmasterAssignment;
use App\Models\Attachment;
use App\Models\Leave\Poolmaster;
use App\Models\LiturgyInfo;
use App\Models\Location;
use App\Models\OfferingSettlement;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Models\ServiceGroup;
use App\Models\Tag;
use App\Services\CalendarFeedService;
use App\Services\FuneralAvailabilityService;
use App\Services\GiroCodeService;
use App\Services\OfferingSettlementFinalizer;
use App\Services\RedirectorService;
use App\Services\ServiceParticipantService;
use App\Services\ServicePublicationService;
use App\Services\ServiceRelatedCityService;
use App\Traits\HandlesAttachmentsTrait;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Class ServiceController
 */
class ServiceController extends Controller
{
    use HandlesAttachmentsTrait;
    use RunsInTransaction;

    /**
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth')->except(['publicLiturgy']);
    }

    /**
     * Synchronize all request-owned relations for a service update.
     *
     * @param  ServiceRequest  $request  Validated service request.
     * @param  Service  $service  Service to update.
     */
    protected function updateFromRequest(ServiceRequest $request, Service $service): void
    {
        $participants = app(ServiceParticipantService::class);
        $participants->associateFromRequest($service, $request);
        $participants->checkPredicantNeeded($service);

        /** @var array<array-key, mixed>|int|string|null $tags */
        $tags = $request->input('tags');
        /** @var list<int|string>|null $serviceGroups */
        $serviceGroups = $request->input('serviceGroups');

        $service->tags()->sync($tags ?: []);
        $service->serviceGroups()->sync(ServiceGroup::createIfMissing($serviceGroups ?: []));
        app(ServiceRelatedCityService::class)->syncFromRequest($service, $request);
        app(ServicePublicationService::class)->syncFromRequest($service, $request);
    }

    /**
     * Build default attributes for a newly created service.
     *
     * @param  string|null  $date  Requested local date and time.
     * @param  City|null  $city  Target city.
     * @return array<string, mixed> Service attributes.
     */
    protected function presetDataForNewService($date = null, ?City $city = null): array
    {
        $data = [];
        $location = $city !== null ? $city->locations->first() : null;
        $parsedDate = ($date ?? '') !== '' ? Carbon::parse($date) : Carbon::parse('next Sunday');
        $defaultTime = $location === null ? '' : ($location->default_time ?? '');
        if ($defaultTime !== '') {
            $parsedDate = Carbon::parse($parsedDate->format('Y-m-d').' '.$defaultTime, 'Europe/Berlin');
        } else {
            $parsedDate = Carbon::parse($parsedDate->format('Y-m-d').' 10:00:00', 'Europe/Berlin');
        }

        return [
            'city_id' => $city !== null ? $city->id : null,
            'date' => $parsedDate->setTimezone('UTC'),
            'location_id' => $location?->id,
        ];
    }

    /**
     * Create a service for a city and redirect to its editor.
     *
     * @param  City  $city  Target city.
     * @param  string|null  $date  Requested service date.
     * @return RedirectResponse Editor redirect.
     */
    public function create(Request $request, City $city, CreateServiceAction $createService, $date = null)
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $service = $createService->create($actor, $this->presetDataForNewService($date, $city));

        return redirect()->route('service.edit', $service->slug);
    }

    /**
     * Create a service from a local event calendar entry.
     *
     * @param  string  $filter  Event calendar filter.
     * @param  string|null  $date  Requested service date.
     * @return RedirectResponse Editor redirect.
     */
    public function createEvent(Request $request, CreateServiceAction $createService, $filter, $date = null)
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $localCalendar = LocalEventCalendarFactory::get($filter);
        $service = $createService->create(
            $actor,
            $localCalendar->presetData($this->presetDataForNewService($date, null)),
        );

        return redirect()->route('service.edit', $service->slug);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  string  $tab  optional tab name
     * @return RedirectResponse|InertiaResponse
     */
    public function edit(Request $request, Service $service, $tab = 'home')
    {
        if ($request->input('tab') === 'ads') {
            return redirect()->route('service.ads', $service->slug);
        }

        return $this->renderEditor($request, $service, 'serviceEditor');
    }

    /** Show the dedicated advertising editor. */
    /**
     * @return mixed
     */
    public function ads(Request $request, Service $service)
    {
        return $this->renderEditor($request, $service, 'serviceAdEditor');
    }

    /**
     * Build the shared service-editor data for the requested editor view.
     *
     * @param  Request  $request  Current request.
     * @param  Service  $service  Service to edit.
     * @param  string  $view  Editor view name.
     * @return InertiaResponse Rendered editor response.
     */
    protected function renderEditor(Request $request, Service $service, string $view): InertiaResponse
    {
        Gate::authorize('update', $service);
        $authUser = Auth::user();
        abort_unless($authUser instanceof User, 403);
        $tab = $request->input('tab', 'home');
        $service->load(
            ['attachments', 'comments', 'bookings', 'liturgyBlocks', 'tags', 'serviceGroups', 'relatedCities', 'adConfigs']
        );
        $service->setAppends(
            [
                'pastors',
                'organists',
                'sacristans',
                'otherParticipants',
                'descriptionText',
                'locationText',
                'dateText',
                'timeText',
                'baptismsText',
                'descriptionText',
                'liturgy',
                'ministriesByCategory',
                'isShowable',
                'isEditable',
                'isDeletable',
                'isMine',
                'titleText',
                'liveDashboardUrl',
                'datetime',
                'seating',
                'remainingCapacity',
                'maximumCapacity',
                'freeSeatsText',
                'hasSeats',

            ]
        );

        $availableCities = $authUser->cities;

        $locations = Location::inCities($authUser->cities->pluck('id'))->get();
        $liturgySheets = LiturgySheets::all();

        $liturgyInfo = LiturgyInfo::select(['id', 'date', 'title', 'litColor'])->orderBy('date')->get();

        $backRoute = RedirectorService::backRoute();

        $tags = Tag::all();
        $serviceGroups = ServiceGroup::all();

        $adsConfig = config('ads');
        $city = $service->city;
        abort_unless($city instanceof City, 404);
        $adChannels = $city->getActiveAdChannels();
        $settlement = OfferingSettlement::query()
            ->where('service_id', $service->id)
            ->where('status', 'finalized')
            ->latest('revision')
            ->first();
        $offeringCertificate = null;
        if (
            $settlement !== null
            && is_string($settlement->pdf_path)
            && app(OfferingSettlementFinalizer::class)->verify($settlement)
        ) {
            $offeringCertificate = [
                'key' => 'offering-certificate',
                'title' => 'Signierte Opferurkunde',
                'extension' => 'pdf',
                'size' => Storage::size($settlement->pdf_path),
                'icon' => 'mdi mdi-file-pdf-box',
                'type' => 'offering-certificate',
                'url' => route('offerings.settlement.download', ['offeringSettlement' => $settlement]),
            ];
        }

        return Inertia::render(
            $view,
            compact(
                'service',
                'locations',
                'tab',
                'tags',
                'serviceGroups',
                'liturgySheets',
                'backRoute',
                'availableCities',
                'liturgyInfo',
                'adsConfig',
                'adChannels',
                'offeringCertificate',
            )
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * @return JsonResponse|RedirectResponse|InertiaResponse
     */
    public function update(ServiceRequest $request, Service $service, UpdateServiceAction $updateService)
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $validatedData = $request->validated();
        $serviceForValidation = clone $service;
        $serviceForValidation->fill($validatedData);
        $data = UpdateServiceData::fromArray($validatedData, [
            'participants' => $request->has('participants') && is_array($request->input('participants'))
                ? $request->input('participants') : null,
            'ministries' => $request->has('ministries') && is_array($request->input('ministries'))
                ? $request->input('ministries') : null,
            'tags' => $this->numericIdList($request->input('tags')),
            'serviceGroups' => $this->scalarList($request->input('serviceGroups')),
            'relatedCities' => is_array($request->input('related_cities'))
                ? $this->numericIdList($request->input('related_cities')) : null,
            'adConfigs' => $request->has('ad_configs') && is_array($request->input('ad_configs'))
                ? $request->input('ad_configs') : ($request->has('ad_configs') ? [] : null),
            'poolmasterAssignment' => $this->validatedPoolmasterAssignment($request, $serviceForValidation),
        ]);
        $result = $updateService->update($actor, $service, $data);
        $service = $result->service;

        $this->handleAttachments($request, $service);
        $this->handleIndividualAttachment($request, $service, 'songsheet');
        $this->handleIndividualAttachment($request, $service, 'sermon_image');

        $success = '';
        $newAssignment = $result->newPoolmasterUser !== null;
        if ($result->changed) {
            if ($result->newPoolmasterUser !== null) {
                Mail::to($result->newPoolmasterUser)->queue(
                    new FuneralPoolmasterAssignment(
                        $service,
                        $result->newPoolmasterUser,
                        $actor->fullName(),
                    )
                );
            }
            $success = 'Der Gottesdienst wurde mit geänderten Angaben gespeichert.';
        }
        $assignmentConflict = $result->assignmentConflict;

        $service->refresh();

        if ($request->input('format', null) == 'json') {
            return \response()->json($service);
        }

        $closeAfterSaving = $request->input('closeAfterSaving', 1);
        if ((bool) $closeAfterSaving) {
            /** @var string $route */
            $route = $request->input('routeBack') ?: '';
            if ($route !== '') {
                $redirect = redirect($route)->with('success', $success);

                return $assignmentConflict
                    ? $redirect->with('message', 'Die Verfügbarkeit hat sich geändert. Die manuelle Einteilung wurde gespeichert.')
                        ->with('type', 'warning')
                    : $redirect;
            } else {
                if (RedirectorService::backRoute() == route('calendar')) {
                    RedirectorService::setReturnRoute(route('calendar', ['date' => $service->date?->format('Y-m')]));
                }

                $redirect = RedirectorService::back();

                return $assignmentConflict
                    ? $redirect->with('message', 'Die Verfügbarkeit hat sich geändert. Die manuelle Einteilung wurde gespeichert.')
                        ->with('type', 'warning')
                    : $redirect;
            }
        } else {
            $redirect = redirect()->route('service.edit', $service->slug);

            return $assignmentConflict
                ? $redirect->with('message', 'Die Verfügbarkeit hat sich geändert. Die manuelle Einteilung wurde gespeichert.')
                    ->with('type', 'warning')
                : $redirect;
        }
    }

    /**
     * Validiert eine optionale, im People-Tab vorgemerkte Poolmaster-Zuordnung.
     *
     * @return array{user: User, poolmaster: Poolmaster, available: bool}|null
     */
    private function validatedPoolmasterAssignment(Request $request, Service $service): ?array
    {
        $assignment = $request->input('_poolmaster_assignment');
        if (! is_array($assignment)) {
            return null;
        }

        $data = validator($assignment, [
            'poolmaster_id' => 'required|integer|exists:poolmasters,id',
            'assigned_user_id' => 'required|integer|exists:users,id',
        ])->validate();
        /** @var int|string $poolmasterId */
        $poolmasterId = $data['poolmaster_id'];
        /** @var int|string $assignedUserId */
        $assignedUserId = $data['assigned_user_id'];
        $poolmaster = Poolmaster::query()->with('pool.cities')->whereKey($poolmasterId)->firstOrFail();
        $user = User::query()->whereKey($assignedUserId)->firstOrFail();
        $actor = Auth::user();
        $serviceDate = $service->date?->copy()->setTimezone('Europe/Berlin')->toDateString();
        $poolmasterDateRange = $serviceDate !== null
            && $poolmaster->start->toDateString() <= $serviceDate
            && ($poolmaster->end->toDateString() >= $serviceDate
                || in_array($serviceDate, app(FuneralAvailabilityService::class)->selectableDatesAfter($poolmaster->end), true));
        $submittedPastors = [];
        $pastorParticipants = $request->input('participants.P', []);
        if (is_array($pastorParticipants)) {
            foreach ($pastorParticipants as $pastor) {
                $pastorId = is_array($pastor) ? ($pastor['id'] ?? null) : $pastor;
                if ((is_int($pastorId) || is_string($pastorId)) && is_numeric($pastorId)) {
                    $submittedPastors[] = (int) $pastorId;
                }
            }
        }
        abort_unless(
            $actor instanceof User
            && $poolmaster->user_id === $actor->id
            && $poolmaster->start->toDateString() <= now('Europe/Berlin')->toDateString()
            && $poolmaster->end->toDateString() >= now('Europe/Berlin')->toDateString()
            && $service->funerals()->exists()
            && $poolmaster->pool !== null
            && $poolmaster->pool->cities->contains('id', $service->city_id)
            && $poolmasterDateRange
            && $poolmaster->pool->poolmasters()->whereKey($user->id)->exists()
            && in_array((int) $user->id, $submittedPastors, true),
            422,
        );

        $availability = app(FuneralAvailabilityService::class)->availabilityForUsers(
            new Collection([$user]),
            (string) $serviceDate,
            (int) $service->id,
        )[0] ?? null;

        return ['user' => $user, 'poolmaster' => $poolmaster, 'available' => $availability['available'] ?? false];
    }

    /**
     * Filtert eine gemischte Eingabeliste auf skalare Zeichenketten.
     *
     * @param  mixed  $value  Rohe Eingabe.
     * @return list<int|string>
     */
    private function scalarList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(
            $value,
            static fn (mixed $item): bool => is_int($item) || is_string($item),
        ));
    }

    /**
     * Filtert eine gemischte Eingabeliste auf numerische IDs.
     *
     * @param  mixed  $value  Rohe Eingabe.
     * @return list<int|string>
     */
    private function numericIdList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(
            $value,
            static fn (mixed $item): bool => (is_int($item) || is_string($item)) && is_numeric($item),
        ));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return RedirectResponse
     */
    public function destroy(Request $request, Service $service, DeleteServiceAction $deleteService)
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $date = $service->date?->format('Y-m');
        $deleteService->delete($actor, $service);

        return redirect()->route('calendar', $date)
            ->with('success', 'Die Veranstaltung wurde gelöscht.');
    }

    /**
     * @param  string  $date  Date for the new service.
     * @return mixed
     */
    public function add(Request $request, City $city, CreateServiceAction $createService, $date)
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        try {
            $parsedDate = Carbon::parse((string) $date, 'Europe/Berlin')->startOfDay()->utc();
        } catch (Throwable) {
            abort(404);
        }

        $data = [
            'city_id' => $city->id,
            'date' => $parsedDate,
            'location_id' => $city->locations->first()?->id,
        ];

        if (($city->konfiapp_default_type ?? '') !== '') {
            $data['konfiapp_event_type'] = $city->konfiapp_default_type;
        }

        $service = $createService->create($actor, $data);

        return redirect()->route('service.edit', $service->slug);
    }

    /**
     * Export a service as iCalendar data using the central serializer.
     *
     * @param  Request  $request  Current request.
     * @param  Service  $service  Service to export.
     * @param  CalendarFeedService  $feeds  Central calendar feed service.
     * @return Response iCalendar response with conditional GET metadata.
     */
    public function ical(Request $request, Service $service, CalendarFeedService $feeds): Response
    {
        Gate::authorize('view', $service);
        $response = $feeds->respond($request, $feeds->renderServices([$service]));
        $response->headers->set(
            'Content-Disposition',
            'inline; filename='.($service->slug ?? (string) $service->id).'.ics',
        );

        return $response;
    }

    /**
     * Return timestamp of last update
     */
    /**
     * @return mixed
     */
    public function lastUpdate()
    {
        $authUser = Auth::user();
        abort_unless($authUser instanceof User, 403);

        $lastUpdated = Service::inCities($authUser->cities->pluck('id'))
            ->orderBy('updated_at', 'desc')
            ->first();
        $lastCreated = Service::inCities($authUser->cities->pluck('id'))
            ->orderBy('created_at', 'desc')
            ->first();
        abort_unless($lastUpdated instanceof Service && $lastCreated instanceof Service, 404);

        $epoch = Carbon::createFromTimestamp(0);
        $updatedAt = $lastUpdated->updated_at ?? $epoch;
        $createdAt = $lastCreated->created_at ?? $epoch;
        if ($updatedAt > $createdAt) {
            $service = $lastUpdated;
            $timestamp = $updatedAt;
        } else {
            $service = $lastCreated;
            $timestamp = $createdAt;
        }

        $route = route(
            'calendar',
            [
                'year' => $service->date?->format('Y'),
                'month' => $service->date?->format('m'),
                'highlight' => $service->id,
                'slave' => 1,
            ]
        );

        // tie in automatic month switching
        /** @var float|int|string $displayTimestamp */
        $displayTimestamp = $authUser->getSetting('display-timestamp', 0);
        $timestamp2 = Carbon::createFromTimestamp($displayTimestamp);
        if ($timestamp2 > $timestamp) {
            $timestamp = $timestamp2;
            $route = route(
                'calendar',
                [
                    'year' => $authUser->getSetting('display-year', date('Y')),
                    'month' => $authUser->getSetting('display-month', date('m')),
                    'slave' => 1,
                ]
            );
        }

        $update = $timestamp->setTimeZone('UTC')->format('Ymd\THis\Z');

        return response()->json(compact('route', 'update', 'service'));
    }

    /**
     * @return JsonResponse
     */
    public function attach(Request $request, Service $service)
    {
        Gate::authorize('update', $service);
        $this->handleAttachments($request, $service);

        return response()->json($service->attachments);
    }

    /**
     * @return JsonResponse
     *
     * @throws \Exception
     */
    public function detach(Request $request, Service $service, Attachment $attachment)
    {
        Gate::authorize('update', $service);
        $attachment = $service->attachments()->findOrFail($attachment->id);
        Storage::delete($attachment->file);
        $service->attachments()->where('id', $attachment->id)->delete();
        $attachment->delete();

        return response()->json($service->attachments);
    }

    /**
     * @param  string  $key  Request key.
     * @return array<mixed>
     */
    private function arrayFromRequest(Request $request, $key)
    {
        if (! $request->has($key)) {
            return [];
        }
        $value = $request->input($key);
        if (! is_array($value)) {
            /** @var string $stringValue */
            $stringValue = $value;
            $value = explode(',', $stringValue);
        }

        return $value;
    }

    /**
     * @param  int  $service
     * @return Response
     */
    public function data(Request $request, $service)
    {
        if ($request->has('load')) {
            $load = $this->arrayFromRequest($request, 'load');
        } else {
            $load = ['location', 'city', 'participants', 'weddings', 'funerals', 'baptisms', 'tags', 'serviceGroups'];
        }
        $serviceQuery = Service::setEagerLoads([])->includeAllEventTypes()->where('slug', $service);

        $appends = $this->arrayFromRequest($request, 'append');

        if ($request->has('fields')) {
            $fields = $this->arrayFromRequest($request, 'fields');
            if (! in_array('id', $fields, true)) {
                $fields[] = 'id';
            }
            if (! in_array('date', $fields, true)) {
                $fields[] = 'date';
            }
            $serviceQuery->select($fields);
        }
        $serviceModel = $serviceQuery->first();
        if ($serviceModel === null) {
            return response()->json(null);
        }
        Gate::authorize('view', $serviceModel);
        if ($request->has('append')) {
            $serviceModel->setAppends($appends);
        }
        foreach ($load as $l) {
            /** @var string $relation */
            $relation = $l;
            $serviceModel->load($relation);
        }

        // NOTE: This overrides buggy JSON conversion in JsonResponse
        return response($serviceModel->toJson())->withHeaders(['Content-Type' => 'application/json']);
    }

    /**
     * Set the sermon for a service
     *
     * @return JsonResponse
     */
    public function setSermon(Request $request, Service $service)
    {
        Gate::authorize('update', $service);
        /** @var array{sermon_id: int|null} $data */
        $data = $request->validate(['sermon_id' => 'int|nullable|exists:sermons,id']);
        $service->update(['sermon_id' => $data['sermon_id']]);

        return response()->json($service);
    }

    /**
     * Create and persist a KonfiApp QR code for a service.
     *
     * @param  Request  $request  QR-code request.
     * @param  Service  $service  Service to encode.
     * @return RedirectResponse QR-code redirect.
     */
    public function createQR(Request $request, Service $service)
    {
        Gate::authorize('update', $service);
        $city = $service->city;
        abort_unless($city instanceof City, 404);
        $apiKey = $city->konfiapp_apikey ?? '';
        if ($apiKey === '') {
            abort(404);
        }

        /** @var array{type: int|null} $validated */
        $validated = $request->validate(['type' => 'nullable|int']);
        /** @var int|null $type */
        $type = $validated['type'] ?? $city->konfiapp_default_type ?? null;
        if ($type === null || $type === 0) {
            abort(403);
        }

        $konfiApp = new KonfiAppIntegration($apiKey);
        $service->konfiapp_event_type = $type;
        $service->konfiapp_event_qr = $konfiApp->createQRCode($service);
        $service->save();

        return redirect()->route('qr', $city->name);
    }

    /**
     * Return a EPC code for donations
     *
     * @return RedirectResponse Redirect to the generated QR code.
     */
    public function epc(Service $service): RedirectResponse
    {
        $city = $service->city;
        abort_unless($city instanceof City, 404);
        $iban = $city->iban ?? '';
        if ($iban === '') {
            abort(404);
        }

        $purpose = $service->offeringGoal() ?: 'Allgemeine Gemeindearbeit';

        return redirect()->route('qrcode', GiroCodeService::codeValue(
            $city->official_name ?: 'Evang. Kirchengemeinde '.$city->name,
            $iban,
            null, // empty amount
            'Spende: '.$purpose,
            $city->bic ?? null,
        ));
    }

    /**
     * Render the public liturgy view for a service.
     *
     * @param  Service  $service  Service to display.
     * @return View Public liturgy view.
     */
    public function publicLiturgy(Service $service)
    {
        return view('services.public.liturgy', compact('service'));
    }
}
