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

namespace App\Http\Controllers\Extranet;

use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Services\CalendarAccessService;
use App\Calendar\Services\CalendarEventQueryService;
use App\Http\Controllers\Controller;
use App\Models\People\User;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/** Controller for public service pages. */
class ServiceController extends Controller
{
    /**
     * Return upcoming services the authenticated user participates in.
     *
     * @return JsonResponse Upcoming services and the authenticated user.
     */
    public function next(): JsonResponse
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $userId = $user->getKey();
        abort_unless(is_int($userId) || is_string($userId), 401);
        $services = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::now('Europe/Berlin')->startOfDay()->utc(),
                end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
                sourceTypes: ['service'],
                userIds: [$userId],
                visibilities: [CalendarEntryVisibility::PUBLIC],
            ),
            app(CalendarAccessService::class)->forUser($user),
            filter: fn (Service $service): bool => $service->event_class === 'service'
                && $this->participatesAsPredicant($service, $userId),
        );

        return response()->json(compact('user', 'services'));
    }

    /**
     * Return past services the authenticated user participates in.
     *
     * @return JsonResponse Past services and the authenticated user.
     */
    public function past(): JsonResponse
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $userId = $user->getKey();
        abort_unless(is_int($userId) || is_string($userId), 401);
        $services = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
                end: CarbonImmutable::now('Europe/Berlin')->endOfDay()->utc()->addSecond(),
                sourceTypes: ['service'],
                userIds: [$userId],
                visibilities: [CalendarEntryVisibility::PUBLIC],
            ),
            app(CalendarAccessService::class)->forUser($user),
            filter: fn (Service $service): bool => $service->event_class === 'service'
                && $this->participatesAsPredicant($service, $userId),
            descending: true,
        );

        return response()->json(compact('user', 'services'));
    }

    /**
     * Return the latest sermon-related services for the authenticated user.
     *
     * @return JsonResponse Services grouped by sermon and the authenticated user.
     */
    public function lastWithSermon(): JsonResponse
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $userId = $user->getKey();
        abort_unless(is_int($userId) || is_string($userId), 401);
        $services = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
                end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
                sourceTypes: ['service'],
                userIds: [$userId],
                visibilities: [CalendarEntryVisibility::PUBLIC],
            ),
            app(CalendarAccessService::class)->forUser($user),
            ['sermon'],
            filter: fn (Service $service): bool => $service->event_class === 'service'
                && $this->participatesInService($service, $userId)
                && $service->sermon !== null,
            descending: true,
        )->groupBy('sermon_id');

        return response()->json(compact('user', 'services'));
    }

    /**
     * Prüft die Predigerbeteiligung der Person am Gottesdienst.
     */
    private function participatesAsPredicant(Service $service, int|string $userId): bool
    {
        foreach ($service->participants as $participant) {
            if (! $participant instanceof User) {
                continue;
            }
            $participantId = $participant->getKey();
            if ((! is_int($participantId) && ! is_string($participantId))
                || (string) $participantId !== (string) $userId) {
                continue;
            }
            $pivot = $participant->getRelation('pivot');
            $category = $pivot instanceof Pivot ? $pivot->getAttribute('category') : null;
            if ($category === 'P') {
                return true;
            }
        }

        return false;
    }

    /**
     * Prüft eine beliebige Mitwirkung der Person am Gottesdienst.
     */
    private function participatesInService(Service $service, int|string $userId): bool
    {
        foreach ($service->participants as $participant) {
            if (! $participant instanceof User) {
                continue;
            }
            $participantId = $participant->getKey();
            if ((is_int($participantId) || is_string($participantId))
                && (string) $participantId === (string) $userId) {
                return true;
            }
        }

        return false;
    }
}
