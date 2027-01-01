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

/**
 * Created by PhpStorm.
 * User: Christoph Fischer
 * Date: 17.08.2019
 * Time: 11:09
 */

namespace App\Http\Controllers\Api;

use App\Actions\Service\AssignServiceParticipants;
use App\Actions\Service\ClaimPredicant;
use App\Actions\Service\DeleteService as DeleteServiceAction;
use App\Actions\Service\UpdateService as UpdateServiceAction;
use App\Actions\Service\UpdateServiceData;
use App\Calendar\Data\CalendarQuery;
use App\Calendar\Services\CalendarAccessService;
use App\Calendar\Services\CalendarEventQueryService;
use App\Http\Controllers\Controller;
use App\Http\Requests\ServiceRequest;
use App\Http\Resources\Calendar\CalendarServicesCollectionResource;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\CalendarWebQueryService;
use App\Services\LiturgyService;
use App\Traits\HandlesAttachmentsTrait;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Class ServiceController
 */
class ServiceController extends Controller
{
    use HandlesAttachmentsTrait;

    /** Initialize the API controller. */
    public function __construct() {}

    /**
     * Return service IDs for a day and city.
     *
     * @param  string  $day  Calendar day in Y-m-d format.
     * @param  City  $city  City to filter.
     * @param  CalendarWebQueryService  $calendarQueries  Central calendar query adapter.
     * @return list<int|string> Authorized service identifiers.
     */
    public function byDayAndCity(string $day, City $city, CalendarWebQueryService $calendarQueries): array
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        try {
            $date = Carbon::parse($day, 'Europe/Berlin')->startOfDay();
        } catch (Throwable) {
            abort(404);
        }

        return $calendarQueries->buildDayServiceIds($date, $city, $user);
    }

    /**
     * @return JsonResponse
     */
    public function show(Service $service)
    {
        $service->load(
            ['location', 'city', 'participants', 'weddings', 'funerals', 'baptisms', 'tags', 'serviceGroups']
        );
        $liturgy = $service->date !== null
            ? LiturgyService::getLiturgyInfoByDate($service->date->toDateString())
            : [];
        /** @var array<string, mixed> $liturgy */
        $service->liturgy = $liturgy;

        return response()->json($service);
    }

    /**
     * Return the calendar services for a month and selected cities.
     *
     * @param  string  $date  Date within the requested month.
     * @param  string  $cities  Comma-separated city IDs.
     * @param  CalendarWebQueryService  $calendarQueries  Central calendar query adapter.
     * @return CalendarServicesCollectionResource Monthly service resources.
     */
    public function byMonth($date, $cities, CalendarWebQueryService $calendarQueries)
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $parsedDate = Carbon::parse((string) $date);
        $start = $parsedDate->copy()->firstOfMonth()->setTime(0, 0, 0);
        $cityIds = array_values(array_filter(
            array_map('trim', explode(',', (string) $cities)),
            static fn (string $cityId): bool => $cityId !== '',
        ));
        $services = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::instance($start)->utc(),
                end: CarbonImmutable::instance($start)->addMonth()->utc(),
                sourceTypes: ['service'],
                cityIds: $cityIds,
            ),
            app(CalendarAccessService::class)->forUser($user),
            filter: static fn (Service $service): bool => $service->event_class === 'service',
        );

        return new CalendarServicesCollectionResource($services);
    }

    /**
     * @return JsonResponse
     */
    public function byUser(User $user)
    {
        $actor = Auth::user();
        abort_unless($actor instanceof User, 401);
        $userId = $user->getKey();
        abort_unless(is_int($userId) || is_string($userId), 404);
        $services = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::now()->startOfDay()->utc(),
                end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
                sourceTypes: ['service'],
                userIds: [$userId],
            ),
            app(CalendarAccessService::class)->forUser($actor),
            filter: static fn (Service $service): bool => $service->event_class === 'service',
        );

        foreach ($services as $service) {
            $liturgy = $service->date !== null
                ? LiturgyService::getLiturgyInfoByDate($service->date->toDateString())
                : [];
            /** @var array<string, mixed> $liturgy */
            $service->liturgy = $liturgy;
        }

        return response()->json(compact('services'))->header('Access-Control-Allow-Origin', '*');
    }

    /**
     * Update a service
     *
     * @param  ServiceRequest  $request  Request with validated data
     * @param  Service  $service  Service model
     * @return JsonResponse Response with new service data
     */
    public function update(ServiceRequest $request, Service $service, UpdateServiceAction $updateService)
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $data = UpdateServiceData::fromArray($request->validated(), [
            'participants' => $request->has('participants') && is_array($request->input('participants'))
                ? $request->input('participants') : null,
            'ministries' => $request->has('ministries') && is_array($request->input('ministries'))
                ? $request->input('ministries') : null,
            'tags' => $request->has('tags') ? $this->idList($request->input('tags')) : null,
            'serviceGroups' => $request->has('serviceGroups') ? $this->idList($request->input('serviceGroups')) : null,
            'relatedCities' => is_array($request->input('related_cities'))
                ? $this->idList($request->input('related_cities')) : null,
            'adConfigs' => $request->has('ad_configs') && is_array($request->input('ad_configs'))
                ? $request->input('ad_configs') : ($request->has('ad_configs') ? [] : null),
        ]);
        $result = $updateService->update($actor, $service, $data);
        $service = $result->service;

        $this->handleAttachments($request, $service);
        $service->refresh();

        return response()->json(compact('service'));
    }

    /**
     * Filtert eine gemischte Eingabeliste auf numerische IDs.
     *
     * @param  mixed  $value  Rohe Eingabe.
     * @return list<int|string>
     */
    private function idList(mixed $value): array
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
     * Assign users to a service
     */
    /**
     * Assign or remove users from service ministries.
     *
     * @param  Request  $request  Request containing ministry and user IDs.
     * @param  Service  $service  Service to update.
     * @return JsonResponse Updated service response.
     */
    public function assign(Request $request, Service $service, AssignServiceParticipants $assignParticipants)
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'ministry' => 'required',
            'users.*' => 'required|int|exists:users,id',
            'exclusive' => 'required|bool',
            'no-toggle' => 'nullable|bool',
        ]);
        $rawMinistries = $data['ministry'] ?? [];
        $rawMinistries = is_array($rawMinistries) ? $rawMinistries : [$rawMinistries];
        $ministries = [];
        foreach ($rawMinistries as $ministry) {
            if (is_int($ministry) || is_string($ministry)) {
                $ministries[] = $ministry;
            }
        }
        $rawUsers = $data['users'] ?? [];
        $users = [];
        if (is_array($rawUsers)) {
            foreach ($rawUsers as $userId) {
                if (is_int($userId) || is_string($userId)) {
                    $users[] = $userId;
                }
            }
        }
        $service = $assignParticipants->assign(
            $actor,
            $service,
            $ministries,
            $users,
            (bool) ($data['exclusive'] ?? false),
            (bool) ($data['no-toggle'] ?? false),
        );
        $service->load(['baptisms', 'funerals', 'weddings', 'participants']);

        return response()->json(compact('service'));
    }

    /**
     * Claim an open predicant assignment for the current user.
     *
     * @param  Service  $service  Service to claim.
     * @return JsonResponse Result of the claim operation.
     */
    public function claimPredicant(Request $request, Service $service, ClaimPredicant $claimPredicant): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $claimPredicant->claim($user, $service);

        return response()->json(['success' => true]);
    }

    /**
     * @return JsonResponse
     */
    public function destroy(Request $request, Service $service, DeleteServiceAction $deleteService)
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $deleteService->delete($actor, $service);

        return response()->json([]);
    }
}
