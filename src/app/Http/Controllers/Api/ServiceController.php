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

use App\Actions\Service\UpdateService as UpdateServiceAction;
use App\Actions\Service\UpdateServiceData;
use App\Events\ServiceRealtimeChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\ServiceRequest;
use App\Http\Resources\Calendar\CalendarServicesCollectionResource;
use App\Models\Calendar\Day;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\CalendarWebQueryService;
use App\Services\LiturgyService;
use App\Services\RoleService;
use App\Traits\HandlesAttachmentsTrait;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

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
     * @param  Day  $day  Calendar day to filter.
     * @param  City  $city  City to filter.
     * @param  CalendarWebQueryService  $calendarQueries  Central calendar query adapter.
     * @return list<int|string> Authorized service identifiers.
     */
    public function byDayAndCity(Day $day, City $city, CalendarWebQueryService $calendarQueries): array
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);

        return $calendarQueries->buildDayServiceIds($day, $city, $user);
    }

    /**
     * @return JsonResponse
     */
    public function show(Service $service)
    {
        $service->load(
            ['location', 'city', 'participants', 'weddings', 'funerals', 'baptisms', 'day', 'tags', 'serviceGroups']
        );
        $day = $service->day;
        $liturgy = $day !== null && $day->date !== null
            ? LiturgyService::getLiturgyInfoByDate($day->date->toDateString())
            : [];
        /** @var array<string, mixed> $liturgy */
        $service->liturgy = $liturgy;
        if ($day !== null && isset($service->liturgy['Bezeichnung']) && $day->name == ''
            && is_string($service->liturgy['title'])) {
            $day->name = $service->liturgy['title'];
        }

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
        $end = $start->copy()->addMonth()->subSecond();
        $ids = $calendarQueries->authorizedServiceSourceIds($start, $start->copy()->addMonth(), $user);
        $services = Service::inCities(explode(',', (string) $cities))
            ->between($start, $end)
            ->whereIn('id', $ids)
            ->ordered()
            ->get();

        return new CalendarServicesCollectionResource($services);
    }

    /**
     * @return JsonResponse
     */
    public function byUser(User $user)
    {
        $services = Service::select('services.*')
            ->with('location', 'city', 'participants', 'funerals', 'baptisms', 'weddings')
            ->whereHas(
                'participants',
                function (Builder $query) use ($user): void {
                    $query->where('user_id', $user->id);
                }
            )->startingFrom(Carbon::now())
            ->ordered()
            ->get();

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
    public function assign(Request $request, Service $service)
    {
        Gate::authorize('update', $service);

        $data = $request->validate([
            'ministry' => 'required',
            'users.*' => 'required|int|exists:users,id',
            'exclusive' => 'required|bool',
            'no-toggle' => 'nullable|bool',
        ]);
        /** @var array<string, mixed> $data */
        $participants = $service->getSyncableParticipantsArray();
        if (! isset($data['ministry']) || ! is_array($data['ministry'])) {
            $data['ministry'] = [$data['ministry'] ?? ''];
        }
        $users = $data['users'] ?? [];
        if (! is_array($users)) {
            $users = [];
        }
        $exclusive = (bool) ($data['exclusive'] ?? false);
        $noToggle = (bool) ($data['no-toggle'] ?? false);
        foreach ($data['ministry'] as $ministry) {
            if (! is_scalar($ministry)) {
                continue;
            }
            $ministry = (string) $ministry;
            if (! isset($participants[$ministry])) {
                $participants[$ministry] = [];
            }
            $existing = $participants[$ministry];
            if ($exclusive) {
                $participants[$ministry] = [];
            }
            foreach ($users as $userId) {
                if (! is_int($userId) && ! is_string($userId)) {
                    continue;
                }
                if (! $noToggle) {
                    if (isset($existing[$userId])) {
                        unset($participants[$ministry][$userId]);
                    } else {
                        $participants[$ministry][$userId]['category'] = $ministry;
                    }
                } else {
                    $participants[$ministry][$userId]['category'] = $ministry;
                }
            }
        }
        $service->syncParticipantsFromArray($participants);
        ServiceRealtimeChanged::dispatch('updated', $service);
        $service->refresh();
        $service->load(['baptisms', 'funerals', 'weddings', 'participants']);

        return response()->json(compact('service'));
    }

    /**
     * Claim an open predicant assignment for the current user.
     *
     * @param  Service  $service  Service to claim.
     * @return JsonResponse Result of the claim operation.
     */
    public function claimPredicant(Service $service): JsonResponse
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        abort_unless($user->hasAnyRole([
            RoleService::ROLE_PREDICANT,
            'Gottesdienstbearbeiter:in',
            RoleService::ROLE_PASTOR,
        ]), 403);

        abort_unless(
            Service::query()
                ->inCities($user->visibleCities()->pluck('cities.id'))
                ->whereKey($service->id)
                ->exists(),
            403
        );

        /** @var int|null $httpError Fehlercode, wenn der Anspruch nicht mehr gültig ist. */
        $httpError = null;
        DB::transaction(function () use ($service, $user, &$httpError): void {
            $lockedService = Service::query()->lockForUpdate()->find($service->id);
            if ($lockedService === null) {
                $httpError = 404;

                return;
            }
            if (! ($lockedService->date?->isToday() === true || $lockedService->date?->isFuture() === true)
                || ! ($lockedService->need_predicant === true && ! $lockedService->pastors()->exists())) {
                $httpError = 422;

                return;
            }

            $lockedService->pastors()->attach($user->id, ['category' => 'P']);
            $lockedService->update(['need_predicant' => false]);
        });
        if ($httpError !== null) {
            abort($httpError);
        }

        return response()->json(['success' => true]);
    }

    /**
     * @return JsonResponse
     */
    public function destroy(Service $service)
    {
        $service->delete();

        return response()->json([]);
    }
}
