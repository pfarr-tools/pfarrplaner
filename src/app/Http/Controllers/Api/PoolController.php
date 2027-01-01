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

namespace App\Http\Controllers\Api;

use App\Models\Leave\Absence;
use App\Models\Leave\Pool;
use App\Models\Leave\Poolmaster;
use App\Models\People\User;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use OpenApi\Attributes as OA;

/**
 * Handles CRUD requests for Pool records.
 *
 * @extends AbstractApiCRUDController<Pool>
 */
class PoolController extends AbstractApiCRUDController
{
    protected string $modelClass = Pool::class;

    /**
     * Return poolmaster assignments overlapping the requested pool period.
     *
     * @param  Request  $request  Authenticated period query.
     * @param  Absence  $absence  Absence whose owner determines the relevant pools.
     * @return JsonResponse Matching assignments with pool and user identifiers.
     */
    #[OA\Get(
        path: '/absences/{absence}/poolmasters/period',
        operationId: 'absencePoolmasters',
        summary: 'Poolmaster assignments overlapping an absence period',
        tags: ['Absence', 'Pool'],
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        parameters: [
            new OA\Parameter(name: 'absence', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Poolmaster assignments', content: new OA\JsonContent(ref: '#/components/schemas/AbsencePoolmasterPeriodResponse')),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function poolmastersForAbsencePeriod(Request $request, Absence $absence): JsonResponse
    {
        Gate::authorize('update', $absence);

        /** @var array{from: string, to: string} $validated */
        $validated = $request->validate([
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
        ]);

        $absence->loadMissing('user.pools');
        $user = $absence->user;
        abort_unless($user instanceof User, 404);
        $poolIds = $user->pools->pluck('id');
        $poolmasters = Poolmaster::query()
            ->with(['user:id,first_name,last_name,title'])
            ->whereIn('pool_id', $poolIds)
            ->whereDate('start', '<=', $validated['to'])
            ->whereDate('end', '>=', $validated['from'])
            ->orderBy('start')
            ->get()
            ->map(static fn (Poolmaster $poolmaster): array => [
                'id' => $poolmaster->id,
                'pool_id' => $poolmaster->pool_id,
                'user_id' => $poolmaster->user_id,
                'name' => $poolmaster->user?->name,
                'start' => $poolmaster->start->toDateString(),
                'end' => $poolmaster->end->toDateString(),
            ]);

        return response()->json(['poolmasters' => $poolmasters]);
    }

    /**
     * Return the planner payload for the pool masters of a given month.
     *
     * @param  Pool  $pool  Requested pool.
     * @param  string  $date  Month in YYYY-MM format.
     * @return JsonResponse Planner data for the requested month.
     */
    public function poolmasters(Pool $pool, string $date): JsonResponse
    {
        $start = Carbon::parse($date.'-01')->startOfDay();
        $end = $start->copy()->endOfMonth();
        $days = Absence::getDaysForPlanner($start->copy());

        /*
        $poolmasters = Poolmaster::where('start', '>=', $start)
            ->where('end', '<=', $end)
            ->get();

        */

        foreach ($days as $dayKey => $day) {
            $days[$dayKey]['show'] = true;
            $days[$dayKey]['absent'] = false;
            $days[$dayKey]['duration'] = 0;
            $days[$dayKey]['absence'] = null;
            $days[$dayKey]['busy'] = false;
            $days[$dayKey]['services'] = 0;
        }

        return response()->json($days);
    }

    /**
     * Return the pools mastered by a user around a given date.
     *
     * @param  User  $user  Requested user.
     * @param  string  $date  Reference date in YYYY-MM-DD format.
     * @return JsonResponse Mastered pools and the relevant period.
     */
    public function mastered(User $user, string $date): JsonResponse
    {
        $dateValue = Carbon::parse($date);
        $mastered = Poolmaster::with(['pool', 'pool.users', 'pool.cities'])
            ->where('user_id', $user->id)
            ->where('start', '<=', now()->startOfDay())
            ->where('end', '>=', now()->endOfDay())
            ->get();

        $startOfRelevantPeriod = $dateValue->copy()->subDays(4)->startOfDay();
        $endOfRelevantPeriod = $dateValue->copy()->addDays(4)->endOfDay();
        $period = [$startOfRelevantPeriod, $endOfRelevantPeriod];

        $users = [];
        foreach ($mastered as $poolmaster) {
            $pool = $poolmaster->pool;
            if ($pool === null) {
                continue;
            }
            foreach ($pool->users as $user) {
                if (! isset($users[$user->id])) {
                    $users[$user->id] = [
                        'absent' => Absence::where('user_id', $user->id)
                            ->where('from', '<=', $date)
                            ->where('to', '>=', $date)
                            ->count() > 0,
                        'services' => Service::userParticipates($user)
                            ->between($startOfRelevantPeriod, $endOfRelevantPeriod)
                            ->ordered()
                            ->get(),
                        'absences' => Absence::where('user_id', $user->id)
                            ->where('from', '<=', $endOfRelevantPeriod)
                            ->where('to', '>=', $startOfRelevantPeriod)
                            ->get(),
                    ];
                }
            }
        }

        return response()->json(compact('users', 'period'));
    }
}
