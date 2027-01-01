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

use App\Models\Comment;
use App\Models\People\User;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stellt die Kommentarbeziehung eines Benutzers bereit.
 */
class UserCommentService
{
    /**
     * Liefert die von einem Benutzer verfassten Kommentare.
     *
     * @return HasMany<Comment, User>
     */
    public function relation(User $user): HasMany
    {
        return $user->hasMany(Comment::class);
    }
}
