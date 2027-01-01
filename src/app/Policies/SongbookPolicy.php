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

use App\Models\Liturgy\Songbook;
use App\Models\People\User;
use App\Services\RoleService;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Regelt den Zugriff auf Liederbücher für Administratoren, lokale Administratoren und Inhaber der Berechtigung liederbuecher-bearbeiten.
 *
 * Die Rollenprüfung gilt für Ansehen, Anlegen, Ändern und Löschen gleichermaßen.
 */
class SongbookPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view the songbook index.
     */
    public function index(User $user): bool
    {
        return $this->viewAny($user);
    }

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
     * Determine whether the user can view the index of all songbooks.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin || $user->isLocalAdmin || $user->hasPermissionTo(RoleService::PERMISSION_SONGBOOKS_EDIT);
    }

    /**
     * Determine whether the user can view the songbook.
     */
    public function view(User $user, Songbook $songbook): bool
    {
        return $user->isAdmin || $user->isLocalAdmin || $user->hasPermissionTo(RoleService::PERMISSION_SONGBOOKS_EDIT);
    }

    /**
     * Determine whether the user can create services.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin || $user->isLocalAdmin || $user->hasPermissionTo(RoleService::PERMISSION_SONGBOOKS_EDIT);
    }

    /**
     * Determine whether the user can update the songbook.
     */
    public function update(User $user, Songbook $songbook): bool
    {
        return $user->isAdmin || $user->isLocalAdmin || $user->hasPermissionTo(RoleService::PERMISSION_SONGBOOKS_EDIT);
    }

    /**
     * Determine whether the user can delete the songbook.
     */
    public function delete(User $user, Songbook $songbook): bool
    {
        return $user->isAdmin || $user->isLocalAdmin || $user->hasPermissionTo(RoleService::PERMISSION_SONGBOOKS_EDIT);
    }

    /**
     * Determine whether the user can restore the songbook.
     */
    public function restore(User $user, Songbook $songbook): bool
    {
        return $user->isAdmin || $user->isLocalAdmin || $user->hasPermissionTo(RoleService::PERMISSION_SONGBOOKS_EDIT);
    }

    /**
     * Determine whether the user can permanently delete the songbook.
     */
    public function forceDelete(User $user, Songbook $songbook): bool
    {
        return $user->isAdmin || $user->isLocalAdmin || $user->hasPermissionTo(RoleService::PERMISSION_SONGBOOKS_EDIT);
    }
}
