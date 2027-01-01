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
use App\Calendar\Services\CalendarAccessService;
use App\Calendar\Services\CalendarEventQueryService;
use App\Helpers\YoutubeHelper;
use App\Integrations\Youtube\YoutubeIntegration;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Models\Streaming\Broadcast;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

/** Controller for diagnosing and fixing live stream settings. */
class StreamingTroubleshooterController extends Controller
{
    /**
     * Show the streaming troubleshooting page with a city's broadcasts and upcoming services.
     *
     * @param  Request  $request  Signed request protecting the troubleshooting page.
     * @param  string  $city  Name of the city whose streaming setup is checked.
     * @return Response Inertia response with the city's broadcasts and services.
     */
    public function index(Request $request, string $city): Response
    {
        $this->ensureValidSignature($request);
        $selectedCity = City::where('name', $city)->first();
        if ($selectedCity === null) {
            abort(404);
        }

        $activeBroadcasts = Broadcast::getActive($selectedCity);
        $inactiveBroadcasts = Broadcast::getInactive($selectedCity);
        $actor = Auth::user();
        $context = $actor instanceof User
            ? app(CalendarAccessService::class)->forUser($actor)
            : CalendarAccessContext::guest();
        $cityId = $selectedCity->getKey();
        $services = (is_int($cityId) || is_string($cityId))
            ? app(CalendarEventQueryService::class)->services(
                new CalendarQuery(
                    start: CarbonImmutable::now('Europe/Berlin')->startOfDay()->utc(),
                    end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
                    sourceTypes: ['service'],
                    cityIds: [$cityId],
                ),
                $context,
                filter: static fn (Service $service): bool => $service->event_class === 'service',
            )
            : new Collection;
        $nextServicesWithStream = $services->filter(
            static function (Service $service): bool {
                $url = $service->getAttribute('youtube_url');

                return is_string($url) && trim($url) !== '';
            },
        )->values();
        $nextServicesWithoutStream = $services->filter(
            static function (Service $service): bool {
                $url = $service->getAttribute('youtube_url');

                return $url === null || (is_string($url) && trim($url) === '');
            },
        )->take(10)->values();

        return Inertia::render('streaming/troubleshooter', [
            'city' => $selectedCity,
            'activeBroadcasts' => $activeBroadcasts,
            'inactiveBroadcasts' => $inactiveBroadcasts,
            'nextServicesWithStream' => $nextServicesWithStream,
            'nextServicesWithoutStream' => $nextServicesWithoutStream,
            'actionUrls' => $this->actionUrls(
                $selectedCity,
                $activeBroadcasts,
                $inactiveBroadcasts,
                $nextServicesWithStream,
                $nextServicesWithoutStream,
            ),
        ]);
    }

    /**
     * Erzeugt signierte Aktions-URLs für die Schaltflächen des Troubleshooters.
     *
     * @param  City  $city  Ausgewählte Kirchengemeinde.
     * @param  list<object>  $activeBroadcasts  Aktive YouTube-Streams.
     * @param  list<object>  $inactiveBroadcasts  Inaktive YouTube-Streams.
     * @param  Collection<int, Service>  $nextServicesWithStream  Gottesdienste mit Stream.
     * @param  Collection<int, Service>  $nextServicesWithoutStream  Gottesdienste ohne Stream.
     * @return array{activateService: array<string, string>, resetService: array<string, string>, activateBroadcast: array<string, string>} Signierte URL-Karten.
     */
    private function actionUrls(
        City $city,
        array $activeBroadcasts,
        array $inactiveBroadcasts,
        $nextServicesWithStream,
        $nextServicesWithoutStream,
    ): array {
        $urls = [
            'activateService' => [],
            'resetService' => [],
            'activateBroadcast' => [],
        ];

        $services = $nextServicesWithStream->concat($nextServicesWithoutStream)->unique('id');
        foreach ($services as $service) {
            $serviceId = $service->getKey();
            if (! is_string($serviceId) && ! is_int($serviceId)) {
                continue;
            }
            $serviceId = (string) $serviceId;
            $urls['activateService'][$serviceId] = URL::signedRoute(
                'streaming.troubleshooter.activateService',
                ['service' => $serviceId]
            );
            $urls['resetService'][$serviceId] = URL::signedRoute(
                'streaming.troubleshooter.resetService',
                ['service' => $serviceId]
            );
        }

        foreach (array_merge($activeBroadcasts, $inactiveBroadcasts) as $broadcast) {
            $broadcastId = method_exists($broadcast, 'getId')
                ? $broadcast->getId()
                : ($broadcast->id ?? null);
            if (! is_string($broadcastId) && ! is_int($broadcastId)) {
                continue;
            }
            $broadcastKey = (string) $broadcastId;
            $urls['activateBroadcast'][$broadcastKey] = URL::signedRoute(
                'streaming.troubleshooter.activateBroadcast',
                ['city' => $city->name, 'broadcast' => $broadcastKey]
            );
        }

        return $urls;
    }

    /**
     * Prüft die signierte URL der Troubleshooter-Aktion.
     *
     * @param  Request  $request  Aktuelle Anfrage.
     */
    private function ensureValidSignature(Request $request): void
    {
        abort_unless((bool) $request->hasValidSignature(), 401);
    }

    /**
     * Activate the broadcast linked to a service and return to the troubleshooting page.
     *
     * @param  Service  $service  Service whose YouTube broadcast should be activated.
     * @return RedirectResponse Redirect to the signed troubleshooting page of the service's city.
     */
    public function activateService(Request $request, Service $service): RedirectResponse
    {
        $this->ensureValidSignature($request);
        $broadcast = Broadcast::get($service);
        if ($broadcast === null) {
            $broadcast = Broadcast::create($service);
            $service->update(['youtube_url' => $broadcast->getSharerUrl()]);
        }
        abort_unless($broadcast !== null, 404);
        $city = $service->city;
        abort_unless($city !== null, 404);
        $broadcast->activate();

        return redirect(URL::signedRoute('streaming.troubleshooter', $city->name));
    }

    /**
     * Activate a YouTube broadcast that is not linked to a service.
     *
     * @param  string  $city  Name of the city whose YouTube account owns the broadcast.
     * @param  string  $broadcast  YouTube broadcast ID to activate.
     * @return RedirectResponse Redirect to the signed troubleshooting page of the city.
     */
    public function activateBroadcast(Request $request, string $city, string $broadcast): RedirectResponse
    {
        $this->ensureValidSignature($request);
        $selectedCity = City::where('name', $city)->first();
        if ($selectedCity === null) {
            abort(404);
        }

        $selectedBroadcast = Broadcast::getFromId($broadcast, $selectedCity);
        abort_unless($selectedBroadcast !== null, 404);
        $selectedBroadcast->activate();

        return redirect(URL::signedRoute('streaming.troubleshooter', $selectedCity->name));
    }

    /**
     * Replace the YouTube broadcast of a service with a newly created one.
     *
     * @param  Service  $service  Service whose YouTube broadcast should be reset.
     * @return RedirectResponse Redirect to the signed troubleshooting page of the service's city.
     */
    public function resetService(Request $request, Service $service): RedirectResponse
    {
        $this->ensureValidSignature($request);
        $city = $service->city;
        abort_unless($city !== null, 404);
        $youtubeUrl = $service->youtube_url;
        abort_unless(is_string($youtubeUrl), 422);
        $youtube = YoutubeIntegration::get($city)->getYoutube();
        $liveBroadcasts = $youtube->liveBroadcasts;
        if (! is_object($liveBroadcasts) || ! method_exists($liveBroadcasts, 'delete')) {
            abort(500);
        }
        $liveBroadcasts->delete(YoutubeHelper::getCode($youtubeUrl));
        $broadcast = Broadcast::create($service);
        $service->update(['youtube_url' => $broadcast->getSharerUrl()]);

        return redirect(URL::signedRoute('streaming.troubleshooter', $city->name));
    }
}
