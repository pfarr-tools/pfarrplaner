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

use App\Calendar\Data\CalendarAccessContext;
use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Services\CalendarEventQueryService;
use App\Integrations\KonfiApp\KonfiAppIntegration;
use App\Integrations\Youtube\YoutubeIntegration;
use App\Mail\OfferingCertificateMail;
use App\Models\OfferingSettlement;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\OfferingSettlementFinalizer;
use App\Services\OfferingSettlementRevisionService;
use App\Services\OfferingSignatureService;
use App\Services\QRService;
use App\Traits\HandlesAttachedImageTrait;
use App\Traits\HandlesAttachmentsTrait;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Controller for handling city-related functionality.
 *
 * Handles CRUD operations and additional functionality such as
 * retrieving models, managing attachments, and generating QR codes
 * for city-related events or services.
 *
 * @extends AbstractCRUDController<City>
 */
class CityController extends AbstractCRUDController
{
    use HandlesAttachedImageTrait;
    use HandlesAttachmentsTrait;

    protected string $modelClass = City::class;

    /** @var class-string<City> Model class used by the shared attachment traits. */
    protected string $model = City::class;

    /**
     * Class constructor.
     *
     * Applies the 'auth' middleware to all routes, except for the 'qr' route.
     */
    public function __construct()
    {
        $this->middleware('auth')->except(['qr', 'publicOfferings', 'savePublicOffering']);
    }

    /**
     * {@inheritDoc}
     */
    protected function getModelsForIndex(): Collection
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        if ($user->isAdmin) {
            return ($this->modelClass)::all();
        } else {
            return $user->cities()->get();
        }
    }

    /**
     * {@inheritDoc}
     */
    protected function getSingleModel(Request $request, $modelId = null, $relations = []): Model
    {
        return parent::getSingleModel($request, $modelId, $relations)->load(['adChannels', 'locations', 'parishes']);
    }

    /**
     * Build editor resources including city-specific permissions and choices.
     *
     * @param  Request  $request  Current editor request.
     * @param  City|null  $model  City being edited, if any.
     * @return array<string, mixed> Editor resource payload.
     */
    protected function getResourcesForEditor(Request $request, $model = null): array
    {
        $data = parent::getResourcesForEditor($request, $model);
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $data['canDelete'] = $user->can('delete', $model);
        /** @var \Illuminate\Database\Eloquent\Collection<int, City> $children */
        $children = $model !== null ? $model->children : collect();
        $data['possibleChildren'] = City::where('is_org', '!=', 1)
            ->whereNull('parent_id')
            ->get()
            ->merge($children)
            ->unique()
            ->sortBy('name');
        $youtubeStreams = $this->loadYoutubeStreams($model instanceof City ? $model : null);
        $data['streams'] = $youtubeStreams['streams'];
        $data['youtubeStreamsError'] = $youtubeStreams['failed'];
        $data['googleConfigured'] = YoutubeIntegration::isConfigured();
        $data['activeTab'] = 'home';
        if ($model !== null) {
            $data['offeringsUrl'] = URL::signedRoute('offerings.public', ['city' => $model]);
            $data['offeringsQrUrl'] = route('offerings.qr', ['city' => $model]);
        }

        return $data;
    }

    /**
     * Load YouTube stream keys for the city editor and report lookup failures.
     *
     * Missing configuration, missing credentials, and API failures are treated
     * as an empty stream list so the city editor remains usable. Lookup
     * failures are logged and flagged for the editor's status hint.
     *
     * @param  City|null  $city  City whose YouTube stream keys should be loaded.
     * @return array{streams: array<string, string>, failed: bool} Loaded streams and failure flag.
     */
    protected function loadYoutubeStreams(?City $city): array
    {
        if ($city === null
            || ! YoutubeIntegration::isConfigured()
            || ! filled($city->google_refresh_token)) {
            return ['streams' => [], 'failed' => false];
        }

        try {
            return [
                'streams' => $this->youtubeIntegrationForCity($city)->getAllStreams(),
                'failed' => false,
            ];
        } catch (Throwable $exception) {
            Log::warning(
                'YouTube stream keys could not be loaded for city ID '.$city->id
                .' after authentication or API failure ('.$exception::class.').'
            );

            return ['streams' => [], 'failed' => true];
        }
    }

    /**
     * Resolve an authenticated YouTube integration for the given city.
     *
     * @param  City  $city  City whose Google credentials should be used.
     * @return YoutubeIntegration Authenticated YouTube integration.
     */
    protected function youtubeIntegrationForCity(City $city): YoutubeIntegration
    {
        return YoutubeIntegration::get($city);
    }

    /**
     * Show QR codes
     *
     * @param  string  $city
     * @return Response
     */
    public function qr(Request $request, $city)
    {
        $resolvedCity = City::where('name', 'like', '%'.Str::replace(['-', 'ae', 'oe', 'ue'], [' ', 'ä', 'ö', 'ü'], $city).'%')->first();
        abort_unless($resolvedCity !== null, 404);

        $today = Carbon::now('Europe/Berlin');
        $dayStart = $today->copy()->startOfDay();
        $dayEnd = $today->copy()->endOfDay()->addSecond();
        $cityId = $resolvedCity->getKey();
        $todayServices = is_int($cityId) || is_string($cityId)
            ? app(CalendarEventQueryService::class)->services(
                new CalendarQuery(
                    start: CarbonImmutable::instance($dayStart)->utc(),
                    end: CarbonImmutable::instance($dayEnd)->utc(),
                    sourceTypes: ['service'],
                    cityIds: [$cityId],
                    visibilities: [CalendarEntryVisibility::PUBLIC],
                ),
                CalendarAccessContext::guest(),
                filter: static fn (Service $service): bool => $service->event_class === 'service',
            )
            : new \Illuminate\Database\Eloquent\Collection;
        $services = $todayServices->filter(
            static fn (Service $service): bool => $service->getAttribute('konfiapp_event_qr') !== null,
        )->values();
        $types = KonfiAppIntegration::isActive($resolvedCity)
            ? KonfiAppIntegration::get($resolvedCity)->listEventTypes()
            : collect();

        $servicesWithoutQR = $todayServices->filter(
            static fn (Service $service): bool => $service->getAttribute('konfiapp_event_qr') === null,
        )->values();

        return Inertia::render('Public/City/QR', [
            'services' => $services,
            'city' => $resolvedCity,
            'types' => $types,
            'servicesWithoutQR' => $servicesWithoutQR,
        ]);
    }

    /**
     * Show the signed public offerings page for a city.
     *
     * @param  Request  $request  Current signed request.
     * @param  City  $city  Selected city.
     * @return Response Public offerings page.
     */
    public function publicOfferings(Request $request, City $city): Response
    {
        $today = Carbon::now('Europe/Berlin')->startOfDay();
        $services = $this->offeringServicesForDate($city, $today);
        $fallback = $services->isEmpty();
        /** @var Collection<int, Service> $nearbyServices */
        $nearbyServices = collect();

        if ($fallback) {
            $services = $this->offeringServicesNearDate($city, $today);
        } else {
            $nearbyServices = $this->offeringServicesNearDate($city, $today)
                ->reject(fn (Service $service): bool => $service->date
                    ?->copy()
                    ->setTimezone('Europe/Berlin')
                    ->toDateString() === $today->toDateString())
                ->values();
        }

        return Inertia::render('Public/City/Offerings', [
            'city' => $city->only(['id', 'name', 'official_name']),
            'services' => $services->map(fn (Service $service): array => $this->publicOfferingService($service))->values(),
            'nearbyServices' => $nearbyServices->map(fn (Service $service): array => $this->publicOfferingService($service))->values(),
            'fallback' => $fallback,
            'denominations' => $this->offeringDenominations(),
            'electronicSignatures' => (bool) $city->electronic_offering_signatures,
        ]);
    }

    /**
     * Save an offering through the signed public city link.
     *
     * @param  Request  $request  Current signed request.
     * @param  City  $city  Selected city.
     * @return RedirectResponse Redirect back to the signed page.
     */
    public function savePublicOffering(
        Request $request,
        City $city,
        OfferingSignatureService $signatureService,
        OfferingSettlementFinalizer $settlementFinalizer,
    ) {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'service_id' => ['required', 'integer'],
            'offering_amount' => ['nullable', 'string', 'max:32'],
            'offering_denominations' => ['nullable', 'array'],
            'offerings_counter1' => ['nullable', 'string', 'max:255'],
            'offerings_counter2' => ['nullable', 'string', 'max:255'],
            'signatures' => ['nullable', 'array'],
            'signatures.*.name' => ['required', 'string', 'max:255'],
            'signatures.*.image' => ['required', 'string'],
        ]);

        $today = Carbon::now('Europe/Berlin')->startOfDay();
        $service = Service::query()
            ->where('city_id', $city->id)
            ->whereKey($data['service_id'])
            ->whereBetween('date', [$today->copy()->subDays(7)->utc(), $today->copy()->addDays(7)->endOfDay()->utc()])
            ->firstOrFail();

        abort_if(filled($service->offering_amount), 409, 'Die Opferangaben wurden bereits gespeichert.');

        /** @var array<int|string, mixed> $denominationsInput */
        $denominationsInput = $data['offering_denominations'] ?? [];
        $denominations = $this->validatedOfferingDenominations($denominationsInput);
        $amount = $this->offeringAmountFromDenominations($denominations);
        if ($amount === null) {
            /** @var string|null $amountInput */
            $amountInput = $data['offering_amount'] ?? null;
            $amount = $this->normalizeOfferingAmount($amountInput);
        }

        abort_unless($amount !== null, 422, 'Bitte eine gültige Opfersumme eingeben.');

        if ($city->electronic_offering_signatures) {
            try {
                $this->validateElectronicSignatures($data, $signatureService);
            } catch (ValidationException $exception) {
                $errors = $exception->errors();
                $messages = $errors['signatures'] ?? [];
                $message = is_array($messages) ? ($messages[0] ?? null) : null;
                abort(422, is_string($message) ? $message : 'Die Unterschriften sind ungültig.');
            }
        }

        DB::beginTransaction();
        try {
            $service->update([
                'offering_amount' => $amount,
                'offering_denominations' => $denominations ?: null,
                'offerings_counter1' => $data['offerings_counter1'] ?? null,
                'offerings_counter2' => $data['offerings_counter2'] ?? null,
            ]);

            if ($city->electronic_offering_signatures) {
                /** @var list<array{name: string, image: string}> $signatures */
                $signatures = $data['signatures'];
                $settlementFinalizer->finalize($service->refresh(), $signatures);
            }
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        if ($city->offering_certificate_email !== null && $city->offering_certificate_email !== '') {
            Mail::to($city->offering_certificate_email)->queue(new OfferingCertificateMail($service->refresh()));
        }

        return back()->with('success', 'Die Opferangaben wurden gespeichert.');
    }

    /**
     * Validate that every named counter supplied a valid PNG signature.
     *
     * @param  array<string, mixed>  $data  Validated request data.
     * @param  OfferingSignatureService  $signatureService  Signature validator.
     *
     * @throws ValidationException When a signer or image is missing.
     */
    private function validateElectronicSignatures(array $data, OfferingSignatureService $signatureService): void
    {
        $names = [$data['offerings_counter1'] ?? null, $data['offerings_counter2'] ?? null];
        $requiredNames = collect(array_map(
            static fn (mixed $name): string => is_string($name) ? trim($name) : '',
            $names,
        ))
            ->filter()
            ->values();
        $signaturesInput = $data['signatures'] ?? [];
        /** @var array<int|string, mixed> $signaturesInput */
        $signatures = collect($signaturesInput);

        if ($requiredNames->isEmpty() || $signatures->count() !== $requiredNames->count()) {
            throw ValidationException::withMessages(['signatures' => 'Für jede Opferzähler:in ist eine Unterschrift erforderlich.']);
        }

        foreach ($requiredNames as $name) {
            $signature = $signatures->firstWhere('name', $name);
            if (! is_array($signature) || ! isset($signature['image'])) {
                throw ValidationException::withMessages(['signatures' => "Die Unterschrift von {$name} fehlt."]);
            }

            $image = $signature['image'];
            if (! is_string($image)) {
                throw ValidationException::withMessages(['signatures' => "Die Unterschrift von {$name} ist ungültig."]);
            }
            $signatureService->validateImage($image);
        }
    }

    /**
     * Render the QR code for the signed public offerings URL.
     *
     * @param  City  $city  Selected city.
     * @return \Illuminate\Http\Response QR code image response.
     */
    public function offeringsQr(City $city)
    {
        $file = QRService::generate(URL::signedRoute('offerings.public', ['city' => $city]));
        $png = file_get_contents($file);
        unlink($file);
        abort_if($png === false, 500, 'Der QR-Code konnte nicht gelesen werden.');

        return response($png)->header('Content-Type', 'image/png');
    }

    /**
     * Download an authorized, integrity-verified archived offering certificate.
     *
     * @param  OfferingSettlement  $offeringSettlement  Archived settlement.
     * @param  OfferingSettlementFinalizer  $finalizer  Integrity verifier.
     * @return StreamedResponse PDF download.
     */
    public function downloadOfferingSettlement(
        OfferingSettlement $offeringSettlement,
        OfferingSettlementFinalizer $finalizer,
    ) {
        $offeringSettlement->load('service.city');
        $service = $offeringSettlement->service;
        abort_unless($service instanceof Service, 404);
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        abort_unless(
            $user->isAdmin || $user->cities->contains('id', $service->city_id),
            403,
        );
        abort_unless($finalizer->verify($offeringSettlement), 409, 'Die Opferurkunde ist nicht mehr integer.');

        abort_unless(is_string($offeringSettlement->pdf_path), 404);

        return Storage::download(
            $offeringSettlement->pdf_path,
            'Opferurkunde-'.$offeringSettlement->id.'-Revision-'.$offeringSettlement->revision.'.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }

    /**
     * Open a finalized offering settlement for an authorized correction.
     *
     * @param  Request  $request  Correction request.
     * @param  Service  $service  Service whose settlement is corrected.
     * @param  OfferingSettlementRevisionService  $revisionService  Revision workflow.
     * @return RedirectResponse Redirect back to the service view.
     */
    public function createOfferingSettlementRevision(
        Request $request,
        Service $service,
        OfferingSettlementRevisionService $revisionService,
    ): RedirectResponse {
        /** @var array{reason: string} $data */
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $revisionService->create($service, $data['reason'], $user);

        return back()->with('success', 'Die Opferabrechnung wurde für eine Korrektur geöffnet.');
    }

    /**
     * Return current-day services for the public offerings page.
     *
     * @param  City  $city  Selected city.
     * @param  Carbon  $date  Local Berlin date.
     * @return Collection<int, Service> Matching services.
     */
    private function offeringServicesForDate(City $city, Carbon $date): Collection
    {
        return $this->publicOfferingServices(
            $city,
            CarbonImmutable::instance($date->copy()->startOfDay())->utc(),
            CarbonImmutable::instance($date->copy()->endOfDay())->utc()->addSecond(),
        );
    }

    /**
     * Return services in the seven-day temporal surroundings of a date.
     *
     * @param  City  $city  Selected city.
     * @param  Carbon  $date  Local Berlin date.
     * @return Collection<int, Service> Nearby services.
     */
    private function offeringServicesNearDate(City $city, Carbon $date): Collection
    {
        return $this->publicOfferingServices(
            $city,
            CarbonImmutable::instance($date->copy()->subDays(7)->startOfDay())->utc(),
            CarbonImmutable::instance($date->copy()->addDays(7)->endOfDay())->utc()->addSecond(),
        );
    }

    /**
     * Liefert öffentliche Gottesdienste mit offenen Opferangaben über die zentrale Kalenderschicht.
     *
     * @param  City  $city  Gemeinde.
     * @param  CarbonImmutable  $start  Beginn des Zeitraums in UTC.
     * @param  CarbonImmutable  $end  Ende des Zeitraums in UTC.
     * @return Collection<int, Service>
     */
    private function publicOfferingServices(City $city, CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        $cityId = $city->getKey();
        if (! is_int($cityId) && ! is_string($cityId)) {
            return new \Illuminate\Database\Eloquent\Collection;
        }

        return app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: $start,
                end: $end,
                sourceTypes: ['service'],
                cityIds: [$cityId],
                visibilities: [CalendarEntryVisibility::PUBLIC],
            ),
            CalendarAccessContext::guest(),
            filter: static function (Service $service): bool {
                if ($service->event_class !== 'service') {
                    return false;
                }
                $amount = $service->getAttribute('offering_amount');

                return $amount === null || $amount === '';
            },
        );
    }

    /**
     * Map a service to the public offerings payload.
     *
     * @param  Service  $service  Service to expose.
     * @return array<string, mixed> Public service data.
     */
    private function publicOfferingService(Service $service): array
    {
        return [
            'id' => $service->id,
            'date' => $service->date?->setTimezone('Europe/Berlin')->format('Y-m-d'),
            'time' => $service->time,
            'title' => $service->titleText(),
            'location' => $service->locationText(),
            'offering_goal' => $service->offeringGoal(),
            'offering_amount' => $service->offering_amount,
            'offering_denominations' => $service->offering_denominations ?? [],
            'offerings_counter1' => $service->offerings_counter1,
            'offerings_counter2' => $service->offerings_counter2,
        ];
    }

    /**
     * Return the supported Euro denominations in cents.
     *
     * @return array<int, string> Denomination labels keyed by cents.
     */
    private function offeringDenominations(): array
    {
        return [
            10000 => '100 €-Scheine',
            5000 => '50 €-Scheine',
            2000 => '20 €-Scheine',
            1000 => '10 €-Scheine',
            500 => '5 €-Scheine',
            200 => '2 €-Münzen',
            100 => '1 €-Münzen',
            50 => '50 Ct.-Münzen',
            20 => '20 Ct.-Münzen',
            10 => '10 Ct.-Münzen',
            5 => '5 Ct.-Münzen',
            2 => '2 Ct.-Münzen',
            1 => '1 Ct.-Münzen',
        ];
    }

    /**
     * Validate and normalize denomination counts.
     *
     * @param  array<string|int, mixed>  $input  Submitted counts.
     * @return array<int|string, int> Normalized positive counts.
     */
    private function validatedOfferingDenominations(array $input): array
    {
        $allowed = $this->offeringDenominations();
        /** @var array<int|string, int> $result */
        $result = [];
        foreach ($input as $cents => $count) {
            /** @var int|string $count */
            abort_unless(array_key_exists((int) $cents, $allowed), 422, 'Ungültige Stückelung.');
            abort_unless(filter_var($count, FILTER_VALIDATE_INT) !== false && (int) $count >= 0, 422, 'Ungültige Stückzahl.');
            if ((int) $count > 0) {
                $result[(string) (int) $cents] = (int) $count;
            }
        }

        return $result;
    }

    /**
     * Calculate a formatted Euro amount from denomination counts.
     *
     * @param  array<int|string, int>  $denominations  Counts keyed by cents.
     * @return string|null Formatted amount or null when no count was entered.
     */
    private function offeringAmountFromDenominations(array $denominations): ?string
    {
        if ($denominations === []) {
            return null;
        }

        $cents = 0;
        foreach ($denominations as $denomination => $count) {
            $cents += (int) $denomination * $count;
        }

        return number_format($cents / 100, 2, '.', '');
    }

    /**
     * Normalize a German or plain decimal offering amount.
     *
     * @param  string|null  $amount  Submitted amount.
     * @return string|null Formatted amount or null for invalid input.
     */
    private function normalizeOfferingAmount(?string $amount): ?string
    {
        if ($amount === null || trim($amount) === '' || preg_match('/^\d{1,3}(?:[. ]?\d{3})*(?:,\d{1,2}|\.\d{1,2})?$/', trim($amount)) !== 1) {
            return null;
        }

        $normalized = str_contains($amount, ',')
            ? str_replace(',', '.', str_replace(['.', ' '], '', trim($amount)))
            : str_replace(' ', '', trim($amount));

        return number_format((float) $normalized, 2, '.', '');
    }
}
