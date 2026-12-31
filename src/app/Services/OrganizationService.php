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
 */

namespace App\Services;

use App\Models\District;
use App\Models\Organization;
use App\Models\People\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Verwaltet zeitliche Zuständigkeiten und historische Zusammenführungen von Organisationen.
 */
class OrganizationService
{
    /**
     * Weist eine Person mit Gültigkeitszeitraum einer Organisation oder einem Bezirk zu.
     */
    public function assign(Organization|District $subject, User $user, string $role, CarbonInterface $validFrom, ?CarbonInterface $validTo = null): void
    {
        $subject->users()->syncWithoutDetaching([
            $user->id => [
                'role' => $role,
                'valid_from' => $validFrom->toDateString(),
                'valid_to' => $validTo?->toDateString(),
            ],
        ]);
    }

    /**
     * Liefert aktive Zuständigkeiten einer Rolle zum Stichtag.
     *
     * @return Collection<int, User>
     */
    public function activeUsers(Organization|District $subject, string $role, CarbonInterface $date): Collection
    {
        $day = $date->toDateString();
        $validToColumn = $subject->users()->getTable().'.valid_to';

        return $subject->users()
            ->wherePivot('role', $role)
            ->wherePivot('valid_from', '<=', $day)
            ->where(static function (EloquentBuilder $query) use ($validToColumn, $day): void {
                $query->whereNull($validToColumn)->orWhere($validToColumn, '>=', $day);
            })
            ->get();
    }

    /**
     * Führt eine Organisation in eine Nachfolgerorganisation über.
     *
     * Die alte Identität bleibt für historische Zuordnungen erhalten; aktive
     * Benutzerzuordnungen werden am Stichtag geschlossen und auf die
     * Nachfolgeorganisation übertragen.
     */
    public function merge(Organization $old, Organization $successor, CarbonInterface $effectiveDate): int
    {
        if ($old->id === $successor->id) {
            return 0;
        }
        $day = $effectiveDate->toDateString();
        $previousDay = $effectiveDate->copy()->subDay()->toDateString();

        return DB::transaction(function () use ($old, $successor, $day, $previousDay): int {
            $activeAssignments = DB::table('organization_user')
                ->where('organization_id', $old->id)
                ->whereDate('valid_from', '<=', $day)
                ->where(static function (QueryBuilder $query) use ($day): void {
                    $query->whereNull('valid_to')->orWhereDate('valid_to', '>=', $day);
                })
                ->get();

            DB::table('organization_user')
                ->where('organization_id', $old->id)
                ->where(static function (QueryBuilder $query) use ($day): void {
                    $query->whereNull('valid_to')->orWhereDate('valid_to', '>=', $day);
                })
                ->update(['valid_to' => $previousDay, 'updated_at' => now()]);
            DB::table('organization_relations')
                ->where('child_organization_id', $old->id)
                ->whereNull('valid_to')
                ->update(['valid_to' => $previousDay, 'updated_at' => now()]);

            $old->update([
                'valid_to' => $day,
                'successor_organization_id' => $successor->id,
            ]);

            $carried = 0;
            foreach ($activeAssignments as $assignment) {
                $exists = DB::table('organization_user')
                    ->where('organization_id', $successor->id)
                    ->where('user_id', $assignment->user_id)
                    ->where('role', $assignment->role)
                    ->whereDate('valid_from', $day)
                    ->exists();
                if (! $exists) {
                    DB::table('organization_user')->insert([
                        'organization_id' => $successor->id,
                        'user_id' => $assignment->user_id,
                        'role' => $assignment->role,
                        'valid_from' => $day,
                        'valid_to' => $assignment->valid_to,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $carried++;
            }

            return $carried;
        });
    }
}
