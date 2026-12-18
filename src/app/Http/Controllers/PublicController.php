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
use GuzzleHttp\Client;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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

        $minDate = $maxDate = Carbon::now()->subDays(8);
        $latest = Service::inCity($resolvedCity)
            ->notHidden()
            ->ordered('DESC')
            ->limit(1)
            ->first();
        if ($latest?->date !== null) {
            $maxDate = $latest->date;
        }

        $serviceList = Service::with(['location', 'day'])
            ->between($minDate, $maxDate)
            ->notHidden()
            ->where('cc', 1)
            ->inCity($resolvedCity)
            ->ordered()
            ->get();
        $count = count($serviceList);
        $groupedServices = $serviceList->groupBy('key_date');

        if ($count !== 0) {
            $firstService = Service::with(['location', 'day'])
                ->between($minDate, $maxDate)
                ->where('cc', 1)
                ->inCity($resolvedCity)
                ->ordered()
                ->first();
            abort_unless($firstService?->date !== null, 404);
            $minDate = $firstService->date;
            $lastService = Service::with(['location', 'day'])
                ->between($minDate, $maxDate)
                ->where('cc', 1)
                ->inCity($resolvedCity)
                ->ordered('DESC')
                ->first();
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

        $service = Service::inCities($cityIds)
            ->notHidden()
            ->startingFrom(Carbon::now()->setTime(0, 0, 0))
            ->where('youtube_url', '!=', '')
            ->ordered()
            ->first();
        if ($service === null) {
            // get the last available service with a stream
            $service = Service::inCities($cityIds)
                ->notHidden()
                ->where('youtube_url', '!=', '')
                ->ordered('DESC')
                ->first();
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
        $serviceModels = Service::whereIn('services.id', explode(',', $serviceIds))
            ->ordered()
            ->get();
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
        $selectedServices = Service::whereIn('id', $selectedServiceIds)->get();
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

        $services = Service::where('city_id', $city->id)
            ->notHidden()
            ->whereHas(
                'participants',
                function (Builder $q) use ($ministries) {
                    return $q->whereIn('category', $ministries);
                }
            )
            ->startingFrom(Carbon::now()->subDays(1))
            ->ordered()
            ->get();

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
