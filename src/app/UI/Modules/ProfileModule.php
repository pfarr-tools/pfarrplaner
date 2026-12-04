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

namespace App\UI\Modules;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Auth;

/**
 * UI-Modul für das Benutzerprofil.
 *
 * Zeigt den vollständigen Namen des angemeldeten Benutzers als Menüeintrag;
 * ohne Anmeldung wird eine AuthenticationException geworfen.
 */
class ProfileModule extends AbstractModule
{
    protected $title = 'Profil';

    protected $icon = 'mdi mdi-account-settings';

    protected $defaultRoute = 'user.profile';

    /**
     * Ergänzt die Menüeinträge um das Profil des angemeldeten Benutzers.
     *
     * Ohne angemeldeten Benutzer wird eine AuthenticationException geworfen.
     *
     * @param  array<int|string, mixed>  $items  Bereits vorhandene Menüeinträge.
     * @return array<int|string, mixed> Erweiterte Menüeinträge.
     *
     * @throws AuthenticationException Bei fehlender Anmeldung.
     */
    public function addItems(array $items): array
    {
        $user = Auth::user() ?? throw new AuthenticationException;
        $items[] = [
            'text' => $user->fullName(),
            'icon' => 'mdi mdi-account-settings',
            'url' => route('user.profile'),
            'active' => request()->is(['user.profile']),
            'inertia' => true,
            'profile' => true,
        ];

        return $items;
    }
}
