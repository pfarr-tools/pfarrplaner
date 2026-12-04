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

use App\Models\Liturgy\Psalm;
use App\Models\People\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Regelt den Zugriff auf Psalme; alle angemeldeten Benutzer dürfen sie uneingeschränkt verwalten.
 *
 * Es werden keine Rollen oder Stadtzuordnungen geprüft.
 */
class PsalmPolicy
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
     * Determine whether the user can view the index of all psalms.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can access the psalm index.
     */
    public function index(User $user): bool
    {
        return $this->viewAny($user);
    }

    /**
     * Determine whether the user can view the psalm.
     *
     * @return mixed
     */
    public function view(User $user, Psalm $psalm)
    {
        return true;
    }

    /**
     * Determine whether the user can create psalms.
     *
     * @return mixed
     */
    public function create(User $user)
    {
        return true;
    }

    /**
     * Determine whether the user can update the psalm.
     *
     * @return mixed
     */
    public function update(User $user, Psalm $psalm)
    {
        return true;
    }

    /**
     * Determine whether the user can delete the psalm.
     *
     * @return mixed
     */
    public function delete(User $user, Psalm $psalm)
    {
        return true;
    }

    /**
     * Determine whether the user can restore the psalm.
     *
     * @return mixed
     */
    public function restore(User $user, Psalm $psalm)
    {
        return true;
    }

    /**
     * Determine whether the user can permanently delete the psalm.
     *
     * @return mixed
     */
    public function forceDelete(User $user, Psalm $psalm)
    {
        return true;
    }
}
