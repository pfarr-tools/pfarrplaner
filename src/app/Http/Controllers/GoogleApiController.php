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
    /** Sitzungsschlüssel für den noch nicht abgeschlossenen OAuth-Vorgang. */
    private const SESSION_KEY = 'google.oauth.pending';

    /** Gültigkeitsdauer des State in Sekunden. */
    private const STATE_TTL_SECONDS = 600;

    /**
     * Protect all Google integration endpoints with authentication.
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Authorize the Google API client or complete an OAuth callback.
     *
     * Beim Start wird ein kryptografisch zufälliger State samt PKCE-Verifier in
     * der Sitzung gespeichert. Der Callback vertraut ausschließlich diesem
     * Eintrag und übernimmt weder Gemeinde noch Zieladresse aus dem Request.
     *
     * @param  Request  $request  Aktuelle Anfrage mit State und optionalem Code.
     * @return Application|RedirectResponse|Redirector|null Redirect response, or null when a token is already available.
     *
     * @throws Google_Exception
     */
    public function auth(Request $request)
    {
        abort_unless(YoutubeIntegration::isConfigured(), 503, 'Die Google-YouTube-Integration ist nicht konfiguriert.');

        if ($request->has('state')) {
            return $this->completeAuthorization($request);
        }

        return $this->startAuthorization($request);
    }

    /**
     * Starte eine neue Autorisierung und hinterlege State und PKCE-Verifier in der Sitzung.
     *
     * Bestehen bereits gültige Tokens, wird der Zugriff ohne erneuten
     * Consent-Dialog aufgefrischt. Andernfalls enthält die Weiterleitung an
     * Google einen einmaligen State sowie einen S256-Code-Challenge.
     *
     * @param  Request  $request  Anfrage mit Gemeinde und optionale Zieladresse.
     * @return RedirectResponse Weiterleitung zum Google-Consent oder zum Ziel.
     *
     * @throws Google_Exception Wenn die Autorisierungs-URL nicht gebaut werden kann.
     */
    private function startAuthorization(Request $request): RedirectResponse
    {
        $cityId = $request->input('city');
        abort_unless(is_int($cityId) || is_string($cityId), 404);
        /** @var City $city */
        $city = City::query()->whereKey($cityId)->firstOrFail();

        $nextStepInput = $request->input('nextStep', '');
        abort_unless(is_string($nextStepInput), 404);
        $applicationUrl = config('app.url');
        abort_unless(is_string($applicationUrl), 500);
        $nextStep = SafeRedirectDestination::normalize(
            $nextStepInput !== '' ? $nextStepInput : '/',
            $applicationUrl
        ) ?? abort(404);

        if (filled($city->google_access_token) && filled($city->google_refresh_token)) {
            $client = $this->newGoogleClient();
            try {
                $token = $client->refreshToken((string) $city->google_refresh_token);
                if (is_array($token) && isset($token['access_token']) && is_string($token['access_token'])) {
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

        $state = bin2hex(random_bytes(32));
        $codeVerifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $currentUserId = $request->user()?->getAuthIdentifier();
        abort_unless(is_int($currentUserId) || is_string($currentUserId), 401);

        Session::put(self::SESSION_KEY, [
            'state' => $state,
            'city_id' => $city->id,
            'user_id' => (string) $currentUserId,
            'next_step' => $nextStep,
            'code_verifier' => $codeVerifier,
            'expires_at' => time() + self::STATE_TTL_SECONDS,
        ]);

        $client = $this->newGoogleClient();
        $client->setState($state);
        $client->getOAuth2Service()->setCodeVerifier($codeVerifier);

        return redirect($client->createAuthUrl());
    }

    /**
     * Schließe den OAuth-Callback nach Prüfung des sitzungsgebundenen State ab.
     *
     * @param  Request  $request  Callback mit State und Autorisierungscode.
     * @return RedirectResponse Weiterleitung zum gespeicherten Ziel.
     *
     * @throws Google_Exception Wenn der Code nicht eingetauscht werden kann.
     */
    private function completeAuthorization(Request $request): RedirectResponse
    {
        $state = $request->input('state');
        abort_unless(is_string($state), 400);
        $pending = $this->validatedPendingAuthorization($request, $state);

        $code = $request->input('code');
        if (! is_string($code) || $code === '') {
            Session::forget(self::SESSION_KEY);
            abort(400);
        }

        /** @var City $city */
        $city = City::query()->whereKey($pending['city_id'])->firstOrFail();
        $applicationUrl = config('app.url');
        abort_unless(is_string($applicationUrl), 500);
        $nextStep = SafeRedirectDestination::normalize($pending['next_step'], $applicationUrl) ?? abort(404);

        $client = $this->newGoogleClient();
        $client->fetchAccessTokenWithAuthCode($code, $pending['code_verifier']);
        $token = $client->getAccessToken();
        abort_unless(is_array($token) && isset($token['access_token']) && is_string($token['access_token']), 500);

        Session::forget(self::SESSION_KEY);
        $refreshToken = $token['refresh_token'] ?? null;
        if (! is_string($refreshToken) || trim($refreshToken) === '') {
            $city->update([
                'google_access_token' => '',
                'google_refresh_token' => '',
            ]);
            Log::warning(
                'Google OAuth callback returned no refresh token for city ID '.$city->id.'.'
            );

            return redirect($nextStep)->with(
                'error',
                'Google hat kein neues Refresh-Token ausgestellt. Bitte verbinde den Google-Zugriff erneut.'
            );
        }

        Session::put('google_access_token', $token);
        $city->update([
            'google_auth_code' => $code,
            'google_access_token' => $token['access_token'],
            'google_refresh_token' => $refreshToken,
        ]);

        return redirect($nextStep);
    }

    /**
     * Prüfe den übergebenen State gegen die Sitzung und gib den Vorgang zurück.
     *
     * @param  Request  $request  Anfrage mit dem angemeldeten Benutzer.
     * @param  string  $state  Vom OAuth-Provider zurückgegebener State.
     * @return array{city_id: int, user_id: string, next_step: string, code_verifier: string} Validierter Vorgang.
     */
    private function validatedPendingAuthorization(Request $request, string $state): array
    {
        /** @var mixed $pending */
        $pending = Session::get(self::SESSION_KEY);
        if (! is_array($pending)
            || ! isset($pending['state'], $pending['city_id'], $pending['user_id'], $pending['next_step'], $pending['code_verifier'], $pending['expires_at'])
            || ! is_string($pending['state'])
            || ! is_int($pending['city_id'])
            || ! is_string($pending['user_id'])
            || ! is_string($pending['next_step'])
            || ! is_string($pending['code_verifier'])
            || ! is_int($pending['expires_at'])
        ) {
            abort(400);
        }

        if (! hash_equals($pending['state'], $state)) {
            abort(400);
        }

        if ($pending['expires_at'] <= time()) {
            Session::forget(self::SESSION_KEY);
            abort(400);
        }

        $currentUserId = $request->user()?->getAuthIdentifier();
        abort_unless(is_int($currentUserId) || is_string($currentUserId), 401);
        if ($pending['user_id'] !== (string) $currentUserId) {
            abort(403);
        }

        return [
            'city_id' => $pending['city_id'],
            'user_id' => $pending['user_id'],
            'next_step' => $pending['next_step'],
            'code_verifier' => $pending['code_verifier'],
        ];
    }

    /**
     * Erzeuge einen Google-Client mit der konfigurierten Anwendung und dem YouTube-Scope.
     *
     * @return Google_Client Vorkonfigurierter Client ohne Token und ohne State.
     */
    private function newGoogleClient(): Google_Client
    {
        /** @var Google_Client $client */
        $client = app(Google_Client::class);
        $googleConfig = config('google');
        abort_unless(is_array($googleConfig), 500);
        $client->setAuthConfig($googleConfig);
        $client->addScope(Google_Service_YouTube::YOUTUBE);
        $client->setRedirectUri(route('google-auth'));
        $client->setAccessType('offline');
        $client->setPrompt('consent');
        $client->setIncludeGrantedScopes(true);

        return $client;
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
