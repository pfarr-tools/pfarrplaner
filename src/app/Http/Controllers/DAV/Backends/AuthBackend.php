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

namespace App\Http\Controllers\DAV\Backends;

use App\Models\People\User;
use App\Services\ApiTokenAuthenticator;
use Illuminate\Support\Facades\Auth;
use Sabre\DAV\Auth\Backend\AbstractBasic;

/** Authenticate SabreDAV requests with Pfarrplaner calendar API tokens. */
class AuthBackend extends AbstractBasic
{
    /**
     * Authenticate a user
     *
     * @return bool
     */
    protected function validateUserPass($username, $password)
    {
        $email = (string) $username;
        $token = (string) $password;
        $user = User::where('email', $email)
            ->where('is_official_user', true)
            ->whereHas('calendarConnections')
            ->first();
        if ($user === null) {
            return false;
        }

        $tokenUser = ApiTokenAuthenticator::findUser($token);
        if ($tokenUser === null
            || $tokenUser->getKey() !== $user->getKey()
            || $user->two_factor_recovery_required_at !== null) {
            return false;
        }
        Auth::login($user);

        return true;
    }
}
