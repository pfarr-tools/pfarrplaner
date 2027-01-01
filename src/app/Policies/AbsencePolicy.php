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

namespace App\Policies;

use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Services\RoleService;
use App\Workflows\AbsenceState;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Class AbsencePolicy
 */
class AbsencePolicy
{
    use HandlesAuthorization;

    /**
     * Create a new policy instance.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * @return bool
     */
    public function view(User $user, Absence $absence)
    {
        return $this->update($user, $absence);
    }

    /**
     * @return bool
     */
    public function create(User $user, ?Absence $absence = null)
    {
        if (($absence !== null) && $this->update($user, $absence)) {
            return true;
        }

        return (bool) $user->manage_absences || $user->hasPermissionTo(RoleService::PERMISSION_LEAVE_EDIT_OTHERS);
    }

    /**
     * @return bool
     */
    public function update(User $user, Absence $absence)
    {
        $absenceUser = $absence->user;
        if ($absenceUser === null) {
            return false;
        }

        if ($user->id == $absenceUser->id) {
            return true;
        }

        // via permission
        if ($user->hasPermissionTo(RoleService::PERMISSION_LEAVE_EDIT_OTHERS)) {
            $cityIds = $absenceUser->homeCities->pluck('id');
            foreach ($user->writableCities as $city) {
                if ($cityIds->contains($city->id) && (! $absenceUser->isPastor)) {
                    return true;
                }
            }
        }

        // via workflow
        if ($absenceUser->vacationAdmins->pluck('id')->contains($user->id)) {
            return true;
        }
        if ($absence->workflow_status !== null && $absence->workflow_status > 0
            && $absenceUser->vacationApprovers->pluck('id')->contains($user->id)) {
            return true;
        }

        return false;
    }

    /**
     * @return bool
     */
    public function delete(User $user, Absence $absence)
    {
        return $this->update($user, $absence);
    }

    /**
     * @return bool
     */
    public function restore(User $user, Absence $absence)
    {
        return $this->delete($user, $absence);
    }

    /**
     * @return bool
     */
    public function forceDelete(User $user, Absence $absence)
    {
        return $this->delete($user, $absence);
    }

    /**
     * Prüft die Berechtigung für einen konkreten Workflow-Übergang einer Abwesenheit.
     */
    public function transition(User $user, Absence $absence, AbsenceState $target): bool
    {
        if ($user->hasRole(RoleService::ROLE_SUPER_ADMIN)) {
            return true;
        }
        if ($this->selfAdminister($user, $absence)
            && in_array($target, [AbsenceState::SELF_ADMINISTERED, AbsenceState::SELF_ADMINISTERED_AND_APPROVED], true)) {
            return true;
        }
        $absenceUser = $absence->user;
        if ($absenceUser === null) {
            return false;
        }
        $isAdmin = $absenceUser->vacationAdmins->pluck('id')->contains($user->id);
        $isApprover = $absenceUser->vacationApprovers->pluck('id')->contains($user->id);
        $current = AbsenceState::fromLegacy($absence->workflow_status) ?? AbsenceState::NEW;

        return match ($target) {
            AbsenceState::CHECKED => $isAdmin || $isApprover,
            AbsenceState::APPROVED => $isApprover && $current !== AbsenceState::NEW,
            AbsenceState::NEW => $isAdmin || $isApprover,
            AbsenceState::SELF_ADMINISTERED, AbsenceState::SELF_ADMINISTERED_AND_APPROVED => false,
        };
    }

    /**
     * Check if the user can manage his own vacation entries
     *
     * @return bool
     */
    public function selfAdminister(User $user, ?Absence $absence = null)
    {
        if ($absence !== null) {
            $absenceUser = $absence->user;
            if (($absenceUser === null) || ($absenceUser->id != $user->id)) {
                return false;
            }
        }

        return ($user->vacationAdmins->count() == 0) && ($user->vacationApprovers->count() == 0);
    }
}
