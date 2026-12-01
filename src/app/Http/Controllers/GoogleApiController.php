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

use App\Integrations\Youtube\YoutubeIntegration;
use App\Models\Places\City;
use App\Models\Service;
use App\Models\Streaming\Broadcast;
use App\Support\SafeRedirectDestination;
use Google_Client;
use Google_Exception;
use Google_Service_YouTube;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;

/**
 * Class GoogleApiController
 */
class GoogleApiController extends Controller
{
    /**
     * Protect all Google integration endpoints with authentication.
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Authorize the Google API client and redirect to the next step or the OAuth consent screen.
     *
     * @return Application|RedirectResponse|Redirector|null Redirect response, or null when a token is already available.
     *
     * @throws Google_Exception
     */
    public function auth(Request $request)
    {
        abort_unless(YoutubeIntegration::isConfigured(), 503, 'Die Google-YouTube-Integration ist nicht konfiguriert.');

        if ($request->has('state')) {
            $stateParam = $request->input('state');
            abort_unless(is_string($stateParam), 404);
            $state = json_decode($stateParam, true);
            abort_unless(is_array($state) && isset($state['city']), 404);
            $city = City::query()->whereKey($state['city'])->firstOrFail();
            $nextStep = $state['nextStep'] ?? '';
        } elseif ($request->has('city')) {
            $city = City::query()->whereKey($request->input('city'))->firstOrFail();
            $nextStep = $request->input('nextStep', '');
        } else {
            abort(404);
        }
        abort_unless(is_string($nextStep), 404);
        $applicationUrl = config('app.url');
        abort_unless(is_string($applicationUrl), 500);
        $nextStep = SafeRedirectDestination::normalize(
            $nextStep !== '' ? $nextStep : '/',
            $applicationUrl
        ) ?? abort(404);

        $client = new Google_Client;
        $googleConfig = config('google');
        abort_unless(is_array($googleConfig), 500);
        $client->setAuthConfig($googleConfig);
        $client->addScope(Google_Service_YouTube::YOUTUBE);
        $client->setRedirectUri(route('google-auth'));
        $client->setAccessType('offline');
        $oauthState = json_encode(['city' => $city->id, 'nextStep' => $nextStep]);
        abort_unless(is_string($oauthState), 500);
        $client->setState($oauthState);
        $client->setIncludeGrantedScopes(true);

        if (! $request->has('code')) {
            if (filled($city->google_access_token) && filled($city->google_refresh_token)) {
                try {
                    $token = $client->refreshToken($city->google_refresh_token);
                    if (isset($token['access_token'])) {
                        $city->update(['google_access_token' => $token['access_token']]);

                        return redirect($nextStep);
                    }
                } catch (\Throwable $exception) {
                    Log::warning(
                        'Google OAuth refresh failed for city ID '.$city->id
                        .' ('.$exception::class.'). Starting authorization again.'
                    );
                }

            }
            if (! (bool) $client->getAccessToken()) {
                $auth_url = $client->createAuthUrl();

                return redirect($auth_url);
            }
        } else {
            $code = $request->input('code');
            abort_unless(is_string($code), 400);
            $client->fetchAccessTokenWithAuthCode($code);
            $token = $client->getAccessToken();
            abort_unless(is_array($token) && isset($token['access_token']), 500);
            Session::put('google_access_token', $token);
            $data = [
                'google_auth_code' => $code,
                'google_access_token' => $token['access_token'],
            ];
            if (isset($token['refresh_token'])) {
                $data['google_refresh_token'] = $token['refresh_token'];
            }
            $city->update($data);

            return redirect($nextStep);
        }

        return null;
    }

    /**
     * Create a YouTube broadcast for a service and return its URLs or a redirect.
     *
     * @param  Request  $request  Request containing the optional json flag.
     * @param  Service  $service  Service the broadcast is created for.
     * @return JsonResponse|RedirectResponse Broadcast URLs as JSON or a redirect back with a status message.
     */
    public function createBroadcast(Request $request, Service $service): JsonResponse|RedirectResponse
    {
        $broadcast = Broadcast::create($service);
        $service->update(['youtube_url' => $broadcast->getSharerUrl()]);
        if ((bool) $request->input('json', false)) {
            return response()->json(
                ['url' => $broadcast->getSharerUrl(), 'liveDashboard' => $broadcast->getLiveDashboardUrl()]
            );
        } else {
            return redirect()->back()->with('success', 'Der Livestream wurde angelegt.');
        }
    }

    /**
     * Delete the YouTube broadcast associated with a service.
     *
     * @param  Service  $service  Service whose broadcast should be deleted.
     * @return RedirectResponse
     */
    public function deleteBroadcast(Service $service)
    {
        Broadcast::delete($service);

        return redirect()->back();
    }

    /**
     * Refresh the YouTube description for a service broadcast.
     *
     * @param  Service  $service  Service whose broadcast should be refreshed.
     * @return RedirectResponse
     */
    public function refreshBroadcast(Service $service)
    {
        $broadcast = Broadcast::get($service);
        abort_unless($broadcast !== null, 404);
        $broadcast->update();

        return redirect()->back()->with('success', 'Die Beschreibung des Gottesdiensts auf YouTube wurde angepasst.');
    }
}
