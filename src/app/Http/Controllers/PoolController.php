<?php

namespace App\Http\Controllers;

use App\Models\Leave\Absence;
use App\Models\Leave\Pool;
use App\Models\People\ListedPerson;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Handles CRUD requests for Pool records.
 *
 * @extends AbstractCRUDController<Pool>
 */
class PoolController extends AbstractCRUDController
{
    protected string $modelClass = Pool::class;

    /** @var class-string<Pool> */
    protected string $model = Pool::class;

    /**
     * @param  Request  $request  Current request.
     * @param  Pool|null  $model  Model being edited.
     * @return array<string, mixed>
     */
    protected function getResourcesForEditor(Request $request, $model = null): array
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        if ($user->isSuperAdmin) {
            $cities = City::query()->get();
            $people = ListedPerson::query()
                ->select(['id', 'first_name', 'last_name', 'title'])
                ->get();
        } else {
            $cities = $user->cities;
            $people = ListedPerson::query()
                ->select(['id', 'first_name', 'last_name', 'title'])
                ->visibleFor($user)
                ->get();
        }

        return compact('cities', 'people');
    }

    /**
     * Render the public view for a pool.
     */
    public function public(Pool $pool): View
    {
        $pool->load('cities.pastors');

        $startOfRelevantPeriod = now()->startOfDay();
        $endOfRelevantPeriod = now()->addMonth()->endOfDay();

        $pastorIds = $pool->cities->flatMap(fn (City $city) => $city->pastors->modelKeys())->unique();
        $absences = Absence::query()
            ->with(['replacements.users', 'replacements.pool', 'replacements.absence'])
            ->whereIn('user_id', $pastorIds)
            ->whereIn('workflow_status', [
                Absence::STATUS_APPROVED,
                Absence::STATUS_SELF_ADMINISTERED,
                Absence::STATUS_SELF_ADMINISTERED_AND_APPROVED,
            ])
            ->where('from', '<=', $endOfRelevantPeriod)
            ->where('to', '>=', $startOfRelevantPeriod)
            ->orderBy('from')
            ->get()
            ->groupBy('user_id')
            ->map(fn (Collection $userAbsences) => $userAbsences->map(
                fn (Absence $absence) => $absence->fullReplacementArray
            ));

        return view(
            'public.pool',
            compact(
                'startOfRelevantPeriod',
                'endOfRelevantPeriod',
                'pool',
                'absences'
            )
        );
    }
}
