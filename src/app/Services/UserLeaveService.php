<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace App\Services;

use App\Models\Leave\Absence;
use App\Models\Leave\Pool;
use App\Models\Leave\Poolmaster;
use App\Models\Leave\Replacement;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Kapselt Abwesenheits-, Vertretungs- und Einsatzlogik eines Benutzers
 * außerhalb des User-Modells.
 */
class UserLeaveService
{
    /**
     * Liefert die Poolzuordnungen des Benutzers.
     *
     * @return BelongsToMany<Pool, User>
     */
    public function poolsRelation(User $user): BelongsToMany
    {
        return $user->belongsToMany(Pool::class);
    }

    /**
     * Liefert die für den Benutzer sichtbaren Pools.
     *
     * @return BelongsToMany<Pool, User>
     */
    public function visiblePoolsRelation(User $user): BelongsToMany
    {
        return $user->belongsToMany(Pool::class, 'pool_user_visibility')->withTimestamps();
    }

    /**
     * Liefert die aktuell laufenden Vertretungen eines Benutzers.
     *
     * @return Collection<int, Replacement>
     */
    public function currentReplacements(User $user): Collection
    {
        return Replacement::with('absence')
            ->whereHas('users', function (Builder $query) use ($user): void {
                $query->where('user_id', $user->id);
            })
            ->where('from', '<=', Carbon::now())
            ->where('to', '>=', Carbon::now())
            ->get();
    }

    /**
     * Liefert die aktuell laufenden Poolverantwortlichkeiten eines Benutzers.
     *
     * @return Collection<int, Poolmaster>
     */
    public function currentlyMasteredPools(User $user): Collection
    {
        return Poolmaster::with('currentReplacements')
            ->where('user_id', $user->id)
            ->where('start', '<=', Carbon::now())
            ->where('end', '>=', Carbon::now())
            ->get();
    }

    /**
     * Liefert die Abwesenheiten, die der Benutzer prüfen muss.
     *
     * @return Collection<int, Absence>
     */
    public function absencesToBeApproved(User $user): Collection
    {
        return Absence::whereIn('user_id', $this->approvableUsers($user)->pluck('id'))
            ->whereIn('workflow_status', [Absence::STATUS_NEW, Absence::STATUS_CHECKED])
            ->get();
    }

    /**
     * Liefert die Benutzer, deren Abwesenheiten der übergebene Benutzer genehmigen darf.
     *
     * @return Collection<int, User>
     */
    public function approvableUsers(User $user): Collection
    {
        $id = $user->id;

        return User::whereHas(
            'approvers',
            function (Builder $query) use ($id): void {
                $query->where('approver_id', $id);
            },
        )->get();
    }

    /**
     * Ermittelt alle Benutzer, deren Abwesenheiten der übergebene Benutzer sehen darf.
     *
     * @return Collection<int, User>
     */
    public function viewableAbsenceUsers(User $user): Collection
    {
        if (! (bool) $user->manage_absences) {
            return new Collection;
        }

        /** @var array<int|string> $ids */
        $ids = [$user->id];

        /** @var array<int|string> $newIds */
        $newIds = User::whereHas(
            'homeCities',
            function (Builder $query) use ($user): void {
                $query->whereIn('cities.id', $user->homeCities->pluck('id'));
            },
        )->where('manage_absences', 1)
            ->pluck('id')->all();
        $ids = array_merge($ids, $newIds);

        if ($user->isPastor || $user->isDeacon) {
            /** @var array<int|string> $newIds */
            $newIds = User::where(
                function (Builder $query2) use ($user): void {
                    $query2->whereHas(
                        'roles',
                        function (Builder $query): void {
                            $query->whereIn('name', [RoleService::ROLE_PASTOR, RoleService::ROLE_DEACON]);
                        },
                    );
                    $query2->whereHas(
                        'homeCities',
                        function (Builder $query) use ($user): void {
                            $query->whereIn('cities.id', $user->cities->pluck('id'));
                        },
                    );
                },
            )->pluck('id')->all();
            $ids = array_merge($ids, $newIds);

            $poolIds = $user->pools()->pluck('pools.id');
            if ($poolIds->isNotEmpty()) {
                /** @var array<int|string> $newIds */
                $newIds = User::whereHas('roles', function (Builder $query): void {
                    $query->whereIn('name', [RoleService::ROLE_PASTOR, RoleService::ROLE_DEACON]);
                })->whereHas('pools', function (Builder $query) use ($poolIds): void {
                    $query->whereIn('pools.id', $poolIds);
                })->pluck('id')->all();
                $ids = array_merge($ids, $newIds);
            }
        } elseif ($user->hasPermissionTo(RoleService::PERMISSION_LEAVE_READ_PASTORS)) {
            $poolIds = $user->visiblePools()->pluck('pools.id');
            if ($poolIds->isNotEmpty()) {
                /** @var array<int|string> $newIds */
                $newIds = User::whereHas('roles', function (Builder $query): void {
                    $query->whereIn('name', [RoleService::ROLE_PASTOR, RoleService::ROLE_DEACON]);
                })->whereHas('pools', function (Builder $query) use ($poolIds): void {
                    $query->whereIn('pools.id', $poolIds);
                })->pluck('id')->all();
                $ids = array_merge($ids, $newIds);
            }
        }

        $ids = array_unique($ids);
        $userQuery = User::whereIn('id', $ids);
        $userQuery->orderBy('last_name');
        $userQuery->orderBy('first_name');

        return $userQuery->get();
    }

    /**
     * Prüft, ob der Benutzer an einem Datum abwesend ist.
     *
     * @throws Exception Bei ungültigem Datum.
     */
    public function isAbsent(User $user, mixed $date, bool $returnAbsence = false): Absence|bool|null
    {
        if (! (bool) $user->manage_absences) {
            return $returnAbsence ? null : false;
        }
        if (! $date instanceof Carbon) {
            /** @var \DateTimeInterface|float|int|string|null $dateValue */
            $dateValue = $date;
            $date = new Carbon($dateValue);
        }
        $absence = Absence::with('user')
            ->where('user_id', $user->id)
            ->where('from', '<=', $date)
            ->where('to', '>=', $date)
            ->first();

        return $absence !== null
            ? ($returnAbsence ? $absence : null)
            : ($returnAbsence ? null : false);
    }

    /**
     * Prüft, ob der Benutzer an einem Datum an einem Gottesdienst teilnimmt.
     *
     * @return Collection<int, Service>|bool|null
     */
    public function isBusy(User $user, mixed $date, bool $returnServices = false): Collection|bool|null
    {
        if (! is_string($date) && ! $date instanceof \DateTimeInterface) {
            return false;
        }
        $services = Service::whereDate('date', $date)->whereHas(
            'participants',
            function (Builder $query) use ($user): void {
                $query->where('user_id', $user->id);
            },
        )->get();

        return count($services) > 0
            ? ($returnServices ? $services : null)
            : ($services->isNotEmpty() ? null : false);
    }

    /**
     * Prüft, ob der Benutzer an einem Datum als Vertretung eingetragen ist.
     *
     * @throws Exception Bei ungültigem Datum.
     */
    public function isReplacement(User $user, mixed $date, bool $returnAbsence = false): Absence|bool|null
    {
        if (! (bool) $user->manage_absences) {
            return $returnAbsence ? null : false;
        }
        if (! $date instanceof Carbon) {
            /** @var \DateTimeInterface|float|int|string|null $dateValue */
            $dateValue = $date;
            $date = new Carbon($dateValue);
        }
        $absence = Absence::where('replacement', $user->id)
            ->where('from', '<=', $date)
            ->where('to', '>=', $date)
            ->first();

        return $absence !== null
            ? ($returnAbsence ? $absence : null)
            : ($returnAbsence ? null : false);
    }

    /**
     * Prüft, ob der Benutzer heute aktive Poolverantwortung für eine Gemeinde hat.
     */
    public function isCurrentlyPoolmasterForCity(User $user, City $city): bool
    {
        return Poolmaster::where('user_id', $user->id)
            ->whereHas('pool', function (Builder $query) use ($city): void {
                $query->whereHas('cities', function (Builder $query2) use ($city): void {
                    $query2->where('city_id', $city->id);
                });
            })
            ->where('start', '<=', now()->endOfDay())
            ->where('end', '>=', now()->startOfDay())
            ->count() > 0;
    }
}
