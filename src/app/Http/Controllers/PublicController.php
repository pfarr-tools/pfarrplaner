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
use App\Documents\PDF;
use App\Mail\ContactFormMessage;
use App\Mail\MinistryRequestFilled;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Rites\Baptism;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Service;
use App\Services\FileNameService;
use App\Services\MinistryService;
use App\Support\SafeRedirectDestination;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use GuzzleHttp\Client;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Class PublicController
 */
class PublicController extends Controller
{
    /**
     * @param  string  $lastName  Last name to look up.
     * @return User|null Gefundener Benutzer oder null.
     */
    protected function findUserByLastName($lastName)
    {
        return User::with('cities')->where('name', 'like', '%'.$lastName)->first();
    }

    /**
     * @return Factory|RedirectResponse|BinaryFileResponse
     */
    /**
     * @param  string  $city  City name.
     * @return View|RedirectResponse|BinaryFileResponse
     */
    public function childrensChurch(Request $request, $city)
    {
        $resolvedCity = City::where('name', 'like', '%'.$city.'%')->first();
        if ($resolvedCity === null) {
            return redirect()->route('home');
        }

        $eventQuery = app(CalendarEventQueryService::class);
        $cityIds = [$resolvedCity->id];
        $minDate = $maxDate = Carbon::now()->subDays(8);
        $latest = $eventQuery->services(
            new CalendarQuery(
                start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
                end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
                sourceTypes: ['service'],
                cityIds: $cityIds,
                visibilities: [CalendarEntryVisibility::PUBLIC],
            ),
            CalendarAccessContext::guest(),
            filter: static fn (Service $service): bool => $service->event_class === 'service',
            descending: true,
            limit: 1,
        )->first();
        if ($latest?->date !== null) {
            $maxDate = $latest->date;
        }

        /** @var EloquentCollection<int, Service> $serviceList */
        $serviceList = new EloquentCollection;
        if (CarbonImmutable::instance($maxDate)->greaterThanOrEqualTo(CarbonImmutable::instance($minDate))) {
            $serviceList = $eventQuery->services(
                new CalendarQuery(
                    start: CarbonImmutable::instance($minDate)->startOfDay()->utc(),
                    end: CarbonImmutable::instance($maxDate)->endOfDay()->addSecond()->utc(),
                    sourceTypes: ['service'],
                    cityIds: $cityIds,
                    visibilities: [CalendarEntryVisibility::PUBLIC],
                ),
                CalendarAccessContext::guest(),
                filter: static fn (Service $service): bool => $service->event_class === 'service'
                    && (bool) $service->cc,
            );
        }
        $count = count($serviceList);
        $groupedServices = $serviceList->groupBy('key_date');

        if ($count !== 0) {
            $firstService = $serviceList->first();
            abort_unless($firstService?->date !== null, 404);
            $minDate = $firstService->date;
            $lastService = $serviceList->last();
            abort_unless($lastService?->date !== null, 404);
            $maxDate = $lastService->date;
        }

        if ($request->is('*/pdf')) {
            return PDF::fromView('reports.childrenschurch.render',
                [
                    'start' => $minDate,
                    'end' => $maxDate,
                    'city' => $resolvedCity,
                    'services' => $groupedServices,
                    'count' => $count,
                ])
                ->download(FileNameService::make('Kinderkirche '.$resolvedCity->name, 'pdf', [$minDate, $maxDate]));
        }

        return view(
            'public.cc',
            [
                'start' => $minDate,
                'end' => $maxDate,
                'city' => $resolvedCity,
                'services' => $groupedServices,
                'count' => $count,
            ]
        );
    }

    /**
     * @param  string|City  $city  City name or model.
     * @return mixed
     */
    public function nextStream($city)
    {
        $cityIds = [];
        if (! $city instanceof City) {
            $cities = explode(',', $city);
            foreach ($cities as $cityName) {
                $city = City::where('name', 'like', '%'.trim($cityName).'%')->first();
                if ($city !== null) {
                    $cityIds[] = $city->id;
                }
            }
        } else {
            $cityIds = [$city->id];
        }
        if (count($cityIds) === 0) {
            abort(404);
        }

        $eventQuery = app(CalendarEventQueryService::class);
        $hasYouTubeStream = static fn (Service $candidate): bool => $candidate->event_class === 'service'
            && (string) ($candidate->youtube_url ?? '') !== '';
        $service = $eventQuery->services(
            new CalendarQuery(
                start: CarbonImmutable::now()->startOfDay()->utc(),
                end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
                sourceTypes: ['service'],
                cityIds: $cityIds,
                visibilities: [CalendarEntryVisibility::PUBLIC],
            ),
            CalendarAccessContext::guest(),
            filter: $hasYouTubeStream,
            limit: 1,
        )->first();
        if ($service === null) {
            $service = $eventQuery->services(
                new CalendarQuery(
                    start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
                    end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
                    sourceTypes: ['service'],
                    cityIds: $cityIds,
                    visibilities: [CalendarEntryVisibility::PUBLIC],
                ),
                CalendarAccessContext::guest(),
                filter: $hasYouTubeStream,
                descending: true,
                limit: 1,
            )->first();
            if ($service === null) {
                abort(404);
            }
        }

        $youtubeUrl = $service->youtube_url;
        abort_unless(is_string($youtubeUrl), 404);
        abort_unless(
            SafeRedirectDestination::usesAllowedHttpsHost($youtubeUrl, [
                'youtube.com',
                'www.youtube.com',
                'youtu.be',
            ]),
            404
        );

        return redirect()->away($youtubeUrl);
    }

    /**
     * @param  string  $ministry  Ministry identifier.
     * @param  mixed  $sender  Requesting sender.
     * @param  string  $services  Comma-separated service identifiers.
     * @return mixed
     */
    public function ministryRequest(Request $request, $ministry, User $user, $services, $sender = null)
    {
        abort_unless((bool) $request->hasValidSignature(), 401);
        $ministryTitles = MinistryService::all(true);
        abort_unless(array_key_exists($ministry, $ministryTitles), 404);
        $serviceIds = (string) $services;
        $serviceModels = $this->signedMinistryServices($serviceIds);
        $report = 'ministryRequest';
        $ministryTitle = $ministryTitles[$ministry];

        return view('reports.ministryrequest.request', [
            'ministry' => $ministry,
            'ministryTitle' => $ministryTitle,
            'user' => $user,
            'services' => $serviceModels,
            'serviceIds' => $serviceIds,
            'report' => $report,
            'sender' => $sender,
        ]);
    }

    /**
     * Lädt die in einem signierten Dienstanfrage-Link benannten Gottesdienste über die zentrale Kalenderschicht.
     *
     * Signierte Links sind öffentliche Ausgaben und zeigen daher ausschließlich öffentlich sichtbare Einträge.
     *
     * @param  string  $serviceIds  Kommagetrennte Gottesdienst-Kennungen.
     * @return EloquentCollection<int, Service>
     */
    private function signedMinistryServices(string $serviceIds): EloquentCollection
    {
        $ids = [];
        foreach (explode(',', $serviceIds) as $serviceId) {
            $trimmed = trim($serviceId);
            if ($trimmed !== '') {
                $ids[] = $trimmed;
            }
        }
        if ($ids === []) {
            return new EloquentCollection;
        }

        return app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
                end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
                sourceTypes: ['service'],
                sourceIds: $ids,
                visibilities: [CalendarEntryVisibility::PUBLIC],
            ),
            CalendarAccessContext::guest(),
            filter: static fn (Service $service): bool => $service->event_class === 'service',
        );
    }

    /**
     * @param  string  $ministry  Ministry identifier.
     * @param  mixed  $sender  Requesting sender.
     * @param  string  $services  Comma-separated service identifiers.
     * @return mixed
     */
    public function ministryRequestFilled(Request $request, $ministry, User $user, $services, $sender = null)
    {
        abort_unless((bool) $request->hasValidSignature(), 401);
        $ministryTitles = MinistryService::all(true);
        abort_unless(array_key_exists($ministry, $ministryTitles), 404);
        $allowedServiceIds = collect(explode(',', (string) $services))
            ->filter()
            ->map(fn (string $serviceId): int => (int) $serviceId);
        $selectedServiceIds = [];
        $requestedServices = $request->input('services', []);
        if (is_array($requestedServices)) {
            /** @var array<array-key, mixed> $requestedServices */
            foreach ($requestedServices as $key => $service) {
                if ((bool) $service && $allowedServiceIds->contains((int) $key)) {
                    $selectedServiceIds[] = (int) $key;
                }
            }
        }
        $selectedServices = $selectedServiceIds === []
            ? new EloquentCollection
            : $this->signedMinistryServices(implode(',', $selectedServiceIds));
        foreach ($selectedServices as $service) {
            $alreadyAssigned = $service->participants()
                ->whereKey($user->getKey())
                ->wherePivot('category', $ministry)
                ->exists();
            if (! $alreadyAssigned) {
                $service->participants()->attach([$user->id => ['category' => $ministry]]);
            }
        }

        if ($sender !== null) {
            $senderUser = User::query()->whereKey($sender)->first();
            if ($senderUser !== null) {
                Mail::to($senderUser->email)
                    ->queue(new MinistryRequestFilled($user, $senderUser, $ministry, $selectedServices));
            }
        }

        $ministryTitle = $ministryTitles[$ministry];

        return view('reports.ministryrequest.thanks', compact('user', 'ministry', 'ministryTitle'));
    }

    /**
     * @param  string  $cityName  City name.
     * @param  string  $ministry  Ministry identifier.
     * @return mixed
     */
    public function ministryPlan($cityName, $ministry)
    {
        $city = City::where('name', 'like', $cityName)->first();
        if ($city === null) {
            abort(404);
        }

        if (str_contains($ministry, ',')) {
            $ministries = collect(explode(',', $ministry));
        } else {
            $ministries = collect([ucfirst($ministry)]);
        }
        $ministries = $ministries->map(
            function (string $item): string {
                return ucfirst(trim($item));
            }
        );

        $ministryCategories = [];
        foreach ($ministries as $ministry) {
            if (is_string($ministry) || is_int($ministry)) {
                $ministryCategories[] = (string) $ministry;
            }
        }
        $services = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::now()->subDay()->startOfDay()->utc(),
                end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
                sourceTypes: ['service'],
                cityIds: [$city->id],
                visibilities: [CalendarEntryVisibility::PUBLIC],
            ),
            CalendarAccessContext::guest(),
            filter: static function (Service $service) use ($city, $ministryCategories): bool {
                if ($service->event_class !== 'service' || (string) $service->city_id !== (string) $city->id) {
                    return false;
                }

                return $service->participants->contains(
                    static function (mixed $participant) use ($ministryCategories): bool {
                        if (! $participant instanceof User) {
                            return false;
                        }
                        $pivot = $participant->getRelation('pivot');
                        $category = $pivot instanceof Pivot
                            ? $pivot->getAttribute('category')
                            : null;

                        return is_scalar($category) && in_array((string) $category, $ministryCategories, true);
                    },
                );
            },
        );

        return view('public.ministries.plan', compact('city', 'ministries', 'services'));
    }

    /**
     * @param  int|string  $id  Rite identifier.
     * @param  string  $type  Rite type.
     * @return Baptism|Funeral|Wedding|null
     */
    protected function getRite($type, $id)
    {
        switch ($type) {
            case 'taufe':
                return Baptism::findOrFail($id);
            case 'beerdigung':
                return Funeral::findOrFail($id);
            case 'trauung':
                return Wedding::findOrFail($id);
        }

        return null;
    }

    /**
     * Ermittelt den Empfängerdatensatz und die zugehörige Empfangs-Spalte.
     *
     * @param  Baptism|Funeral|Wedding  $rite  Geladene Kasualie.
     * @param  string  $type  Kasualientyp der Route.
     * @param  Request  $request  Signierte Anfrage.
     * @return array{spouse: string|null, receivedField: string} Eheperson und Spaltenname.
     */
    private function resolveDimissorialTarget(Baptism|Funeral|Wedding $rite, string $type, Request $request): array
    {
        if ($type === 'trauung') {
            $spouse = $request->input('spouse');
            abort_unless(is_string($spouse) || is_int($spouse), 404);
            $spouse = (string) $spouse;
            abort_unless(in_array($spouse, ['1', '2'], true), 404);
            abort_unless((bool) $rite->getAttribute('spouse'.$spouse.'_needs_dimissorial'), 403);

            return [
                'spouse' => $spouse,
                'receivedField' => 'spouse'.$spouse.'_dimissorial_received',
            ];
        }

        abort_unless((bool) $rite->getAttribute('needs_dimissorial'), 403);

        return ['spouse' => null, 'receivedField' => 'dimissorial_received'];
    }

    /**
     * @param  int|string  $id  Rite identifier.
     * @param  string  $type  Document type.
     * @return mixed
     */
    public function showDimissorial(Request $request, $type, $id)
    {
        abort_unless((bool) $request->hasValidSignature(), 401);
        $rite = $this->getRite($type, $id);
        abort_if($rite === null, 404);

        $target = $this->resolveDimissorialTarget($rite, $type, $request);
        $dimissorialReceived = (bool) $rite->getAttribute($target['receivedField']);
        $rite->load(['service.pastors', 'service.city']);
        $type = ucfirst($type);
        $spouse = $target['spouse'];

        return view('public.dimissorial.show', compact('rite', 'type', 'id', 'spouse', 'dimissorialReceived'));
    }

    /**
     * @param  int|string  $id  Rite identifier.
     * @param  string  $type  Document type.
     * @return mixed
     */
    public function grantDimissorial(Request $request, $type, $id)
    {
        abort_unless((bool) $request->hasValidSignature(), 401);
        $rite = $this->getRite($type, $id);
        abort_if($rite === null, 404);

        $target = $this->resolveDimissorialTarget($rite, $type, $request);
        if (! (bool) $rite->getAttribute($target['receivedField'])) {
            $rite->update([$target['receivedField'] => Carbon::now()]);
        }
        $rite->load(['service.pastors', 'service.city']);
        $type = ucfirst($type);

        return view('public.dimissorial.thanks', compact('rite', 'type'));
    }

    /**
     * @return mixed
     */
    public function submitContactForm(Request $request)
    {
        /**
         * @var array{
         *     name: string,
         *     email: string,
         *     subject: string,
         *     message: string,
         *     'g-recaptcha-response': string
         * } $data
         */
        $data = $request->validate([
            'name' => 'required|string',
            'email' => 'required|email',
            'subject' => 'required|string',
            'message' => 'required|string',
            'g-recaptcha-response' => 'required',
        ]);

        $client = new Client;
        $response = $client->post('https://www.google.com/recaptcha/api/siteverify', [
            'query' => [
                'secret' => config('recaptcha.secret'),
                'response' => $data['g-recaptcha-response'],
            ],
        ]);
        $captchaResult = json_decode($response->getBody(), true);
        if (! is_array($captchaResult) || ! (bool) ($captchaResult['success'] ?? false)) {
            abort(403);
        }

        Mail::to('christoph.fischer@elkw.de')->queue(new ContactFormMessage($data));

        return response('OK');
    }

    /**
     * @return mixed
     */
    public function whatIs()
    {
        $count = [
            'cities' => City::count(),
            'users' => User::where('is_official_user', true)->count(),
            'services' => Service::count(),
        ];

        $packageContents = file_get_contents(base_path('package.json'));
        abort_unless(is_string($packageContents), 500);
        /** @var array{version: string} $packageConfig */
        $packageConfig = json_decode($packageContents, true);
        $version = $packageConfig['version'];

        $recaptchaKey = config('recaptcha.key');

        return view('whatis', compact('count', 'version', 'recaptchaKey'));
    }
}
