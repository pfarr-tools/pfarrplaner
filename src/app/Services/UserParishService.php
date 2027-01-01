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

use App\Models\Parish;
use App\Models\People\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Kapselt die Pfarramtszuordnungen eines Benutzers außerhalb des User-Modells.
 */
class UserParishService
{
    /**
     * Liefert die Pfarramtszuordnungen eines Benutzers.
     *
     * @return BelongsToMany<Parish, User>
     */
    public function relation(User $user): BelongsToMany
    {
        return $user->belongsToMany(Parish::class)->withTimestamps();
    }
}
