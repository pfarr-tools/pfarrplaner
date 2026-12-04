<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace App\Policies;

use App\Models\Calendar\External\CalendarConnection;
use App\Models\People\User;

/** Authorizes users to manage their own external calendar connections. */
class CalendarConnectionPolicy
{
    /** Allow an authenticated user to create a connection owned by them. */
    public function create(User $user): bool
    {
        return true;
    }

    /** Allow a user to view only their own calendar connection. */
    public function view(User $user, CalendarConnection $calendarConnection): bool
    {
        $connectionOwnerId = $calendarConnection->getAttribute('user_id');
        $userId = $user->getKey();

        return is_numeric($connectionOwnerId)
            && is_numeric($userId)
            && (int) $connectionOwnerId === (int) $userId;
    }

    /** Allow a user to update only their own calendar connection. */
    public function update(User $user, CalendarConnection $calendarConnection): bool
    {
        return $this->view($user, $calendarConnection);
    }

    /** Allow a user to delete only their own calendar connection. */
    public function delete(User $user, CalendarConnection $calendarConnection): bool
    {
        return $this->view($user, $calendarConnection);
    }
}
