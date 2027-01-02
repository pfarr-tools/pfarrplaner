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

use App\Calendar\Data\CalendarQuery;
use App\Calendar\Services\CalendarAccessService;
use App\CalendarLinks\AbstractCalendarLink;
use App\CalendarLinks\CalendarLinks;
use App\Http\Middleware\Support\LegacyApiTokenRotation;
use App\Models\Calendar\CalendarEntry;
use App\Models\People\User;
use App\Services\ApiTokenAuthenticator;
use App\Services\CalendarFeedResponseService;
use App\Services\CalendarFeedService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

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
     * @param  Request  $request  Current request.
     * @param  CalendarFeedService  $feeds  Calendar feed service.
     * @return \Symfony\Component\HttpFoundation\Response Calendar response.
     */
    public function private($name, $token, Request $request, CalendarFeedService $feeds)
    {
        $this->checkToken($token);
        $user = $this->user;
        abort_unless($user instanceof User, 401);
        $userId = $user->getKey();
        abort_unless(is_int($userId) || is_string($userId), 401);
        $query = new CalendarQuery(
            start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
            end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
            sourceTypes: ['service'],
            userIds: [$userId],
        );
        $entries = $feeds->query($user, $query)->filter(
            static fn (CalendarEntry $entry): bool => ($entry->metadata['event_class'] ?? 'service') === 'service',
        )->values();

        return $feeds->respond($request, $feeds->renderLegacy($entries, 'service'));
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
        $tokenUser = ApiTokenAuthenticator::findUserForCalendarFeed($token);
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
     * @param  Request  $request  Current request.
     * @param  CalendarFeedService  $feeds  Calendar feed service.
     * @return \Symfony\Component\HttpFoundation\Response Calendar response.
     */
    public function byLocation($locationIds, $token, Request $request, CalendarFeedService $feeds)
    {
        $this->checkToken($token);
        $user = $this->user;
        abort_unless($user instanceof User, 401);
        $cityIds = array_values(array_filter(
            array_map('trim', explode(',', (string) $locationIds)),
            static fn (string $id): bool => $id !== '',
        ));
        $query = new CalendarQuery(
            start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
            end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
            sourceTypes: ['service'],
            cityIds: $cityIds,
        );
        $entries = $feeds->query($user, $query)->filter(
            static fn (CalendarEntry $entry): bool => ($entry->metadata['event_class'] ?? 'service') === 'service',
        )->values();

        return $feeds->respond($request, $feeds->renderLegacy($entries, 'service'));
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
     * @param  Request  $request  Current request.
     * @param  CalendarFeedService  $feeds  Calendar feed service.
     * @return \Symfony\Component\HttpFoundation\Response Calendar response.
     */
    public function absences(User $user, $token, Request $request, CalendarFeedService $feeds)
    {
        $this->checkToken($token);
        $tokenUser = $this->user;
        abort_unless($tokenUser instanceof User, 401);
        abort_unless($tokenUser->getKey() === $user->getKey(), 403);
        $query = new CalendarQuery(
            start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
            end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
            sourceTypes: ['absence'],
        );
        $viewableAbsenceUserIds = [];
        foreach ($tokenUser->getViewableAbsenceUsers() as $viewableUser) {
            $viewableId = $viewableUser->getKey();
            if (is_int($viewableId) || is_string($viewableId)) {
                $viewableAbsenceUserIds[] = $viewableId;
            }
        }
        $context = app(CalendarAccessService::class)
            ->forUser($tokenUser, $viewableAbsenceUserIds);
        $entries = $feeds->query($tokenUser, $query, $context);

        return $feeds->respond($request, $feeds->renderLegacy($entries, 'absence'));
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
     * @param  string  $key  Calendar link key from route.
     * @param  CalendarFeedResponseService  $responses  Feed response service.
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function export(
        Request $request,
        User $user,
        string $token,
        string $key,
        CalendarFeedResponseService $responses,
    ) {
        $token = (string) $token;
        $tokenUser = ApiTokenAuthenticator::findUserForCalendarFeed($token);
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
        $response = $responses->respond($request, $calendarLink->exportFeed($request, $user));
        $response->headers->set('Content-Disposition', 'attachment; filename="'.$calendarLink->filename().'"');

        return $response;
    }
}
