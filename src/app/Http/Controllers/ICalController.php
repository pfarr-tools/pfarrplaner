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

use App\CalendarLinks\AbstractCalendarLink;
use App\CalendarLinks\CalendarLinks;
use App\Http\Middleware\Support\LegacyApiTokenRotation;
use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Models\Service;
use App\Services\ApiTokenAuthenticator;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Class ICalController
 */
class ICalController extends Controller
{
    /** @var User */
    protected $user = null;

    /**
     * Stream the private service calendar for a named person.
     *
     * @param  string  $name  Person name to search.
     * @param  string  $token  API token.
     * @return \Illuminate\Http\Response Calendar response.
     */
    public function private($name, $token)
    {
        $this->checkToken($token);
        $services = Service::with(['location'])
            ->where(
                function (Builder $query) use ($name) {
                    $query->where('pastor', 'like', '%'.$name.'%')
                        ->orWhere('organist', 'like', '%'.$name.'%')
                        ->orWhere('sacristan', 'like', '%'.$name.'%');
                }
            )->get();
        $raw = View::make(
            'ical.ical',
            ['services' => $services, 'action' => 'private', 'token' => $token, 'key' => $name]
        )->render();

        $raw = str_replace(
            "\r\n\r\n",
            "\r\n",
            str_replace('@@@@', "\r\n", str_replace("\n", "\r\n", str_replace("\r\n", '@@@@', $raw)))
        );

        return response($raw)
            ->header('Cache-Control', 'must-revalidate, post-check=0, pre-check=0')
            ->header('Expires', '0')
            ->header('Content-Type', 'text/calendar');
    }

    /**
     * Authentifiziert eine iCalendar-Anfrage und merkt sich deren Nutzer.
     *
     * Ein Legacy-Wert wird nach Ablauf der Rotationsfrist abgelehnt; gültige
     * persönliche Sanctum-Tokens behalten ihre Gültigkeit.
     *
     * @param  string  $token  Zu prüfende API-Zugangsdaten.
     * @return void
     */
    protected function checkToken($token)
    {
        $token = (string) $token;
        $tokenUser = ApiTokenAuthenticator::findUser($token);
        if ($tokenUser === null
            || (LegacyApiTokenRotation::matchesLegacyCredential($tokenUser, $token)
                && LegacyApiTokenRotation::isRevoked($tokenUser))
            || $tokenUser->two_factor_recovery_required_at !== null) {
            abort(401);
        }
        $this->user = $tokenUser;
    }

    /**
     * Stream the service calendar for selected locations.
     *
     * @param  string  $locationIds  Comma-separated location IDs.
     * @param  string  $token  API token.
     * @return \Illuminate\Http\Response Calendar response.
     */
    public function byLocation($locationIds, $token)
    {
        $this->checkToken($token);
        $services = Service::with(['location'])
            ->inCities(explode(',', $locationIds))
            ->get();
        $raw = View::make(
            'ical.ical',
            ['services' => $services, 'action' => 'gemeinden', 'token' => $token, 'key' => $locationIds]
        )->render();

        $raw = str_replace(
            "\r\n\r\n",
            "\r\n",
            str_replace('@@@@', "\r\n", str_replace("\n", "\r\n", str_replace("\r\n", '@@@@', $raw)))
        );

        return response($raw)
            ->header('Cache-Control', 'must-revalidate, post-check=0, pre-check=0')
            ->header('Expires', '0')
            ->header('Content-Type', 'text/calendar');
    }

    /*
     * Export absences as ical
     *
     */
    /**
     * Stream the visible absences for a user as iCalendar data.
     *
     * @param  User  $user  User whose visible absences are exported.
     * @param  string  $token  API token.
     * @return \Illuminate\Http\Response Calendar response.
     */
    public function absences(User $user, $token)
    {
        $this->checkToken($token);

        $users = $user->getViewableAbsenceUsers();
        $userId = $user->id;
        $absences = Absence::whereIn('user_id', $users->pluck('id'))
            ->orWhere(
                function (Builder $query2) use ($userId) {
                    $query2->whereHas(
                        'replacements',
                        function (Builder $query) use ($userId) {
                            $query->where('user_id', $userId);
                        }
                    );
                }
            )->get();

        $raw = View::make('ical.absences', compact('user', 'absences', 'token'))->render();
        $raw = str_replace(
            "\r\n\r\n",
            "\r\n",
            str_replace('@@@@', "\r\n", str_replace("\n", "\r\n", str_replace("\r\n", '@@@@', $raw)))
        );

        return response($raw)
            ->header('Cache-Control', 'must-revalidate, post-check=0, pre-check=0')
            ->header('Expires', '0')
            ->header('Content-Type', 'text/calendar');
    }

    /**
     * @return Response
     */
    public function connect()
    {
        $calendarLinks = CalendarLinks::all();
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $cities = $user->cities;

        return Inertia::render('OutlookExport/Connect', compact('calendarLinks', 'cities'));
    }

    /**
     * Create a one-time Sanctum token for a user-requested calendar subscription.
     *
     * @param  Request  $request  Authenticated session request from the calendar page.
     * @return JsonResponse The one-time plaintext credential for the generated URL.
     */
    public function createCalendarToken(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('update', $user);
        $token = $user->createToken('Kalender-Feed', ['calendar:feed'])->plainTextToken;

        return response()->json(['token' => $token]);
    }

    /**
     * Render the setup page for a calendar link.
     *
     * @param  string  $key  Calendar link key from the route.
     * @return mixed The setup view of the matching calendar link.
     */
    public function setup(string $key)
    {
        $calendarLink = CalendarLinks::findKey($key);
        abort_unless($calendarLink !== null, 404);

        return $calendarLink->setupView();
    }

    /**
     * Stream the calendar export for a user after validating the API token.
     *
     * Rotierte Legacy-Zugangsdaten werden nach Ablauf der Gnadenfrist abgelehnt.
     *
     * @param  Request  $request  Current request carrying export options.
     * @param  User  $user  User whose calendar is exported.
     * @param  string  $token  API token from the route.
     * @param  string  $key  Calendar link key from the route.
     * @return Application|ResponseFactory|StreamedResponse|void
     */
    public function export(Request $request, User $user, string $token, string $key)
    {
        $token = (string) $token;
        $tokenUser = ApiTokenAuthenticator::findUser($token);
        if ($tokenUser === null
            || $tokenUser->getKey() !== $user->getKey()
            || (LegacyApiTokenRotation::matchesLegacyCredential($tokenUser, $token)
                && LegacyApiTokenRotation::isRevoked($tokenUser))
            || $tokenUser->two_factor_recovery_required_at !== null) {
            return abort(403);
        }

        /** @var AbstractCalendarLink $calendarLink */
        $calendarLink = CalendarLinks::findKey($key);
        abort_unless($calendarLink !== null, 404);
        $calendarLink->setData(array_merge($calendarLink->getData(), [
            'user' => $user->getKey(),
            'token' => $token,
            'key' => $key,
        ]));

        $expires = 0;
        $data = $calendarLink->export($request, $user);

        return response()->streamDownload(function () use ($data) {
            echo is_string($data) ? $data : '';
        }, $calendarLink->filename(), [
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => $expires,
            'Content-Type' => 'text/calendar',
        ]);
    }
}
