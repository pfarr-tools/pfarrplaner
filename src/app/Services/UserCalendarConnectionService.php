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

use App\Models\Calendar\External\CalendarConnection;
use App\Models\People\User;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kapselt die Kalenderverbindungen eines Benutzers außerhalb des User-Modells.
 */
class UserCalendarConnectionService
{
    /**
     * Liefert die Kalenderverbindungen eines Benutzers.
     *
     * @return HasMany<CalendarConnection, User>
     */
    public function relation(User $user): HasMany
    {
        return $user->hasMany(CalendarConnection::class);
    }
}
