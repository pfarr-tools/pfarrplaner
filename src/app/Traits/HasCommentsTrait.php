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

/**
 * Created by PhpStorm.
 * User: Christoph Fischer
 * Date: 13.05.2019
 * Time: 18:50
 */

namespace App\Traits;

use App\Models\Comment;
use App\Models\People\User;
use App\Support\LegacyCompatibleMorphMany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Auth;

/**
 * Trait HasCommentsTrait
 */
trait HasCommentsTrait
{
    /**
     * @return mixed
     */
    public function publicComments()
    {
        return $this->comments()->where('private', 0);
    }

    /**
     * Liefert die Kommentare des Modells inklusive historischer FQCN-Zuordnungen.
     *
     * @return MorphMany<Comment, $this>
     */
    public function comments(): MorphMany
    {
        $instance = $this->newRelatedInstance(Comment::class);

        return new LegacyCompatibleMorphMany(
            $instance->newQuery(),
            $this,
            $instance->qualifyColumn('commentable_type'),
            $instance->qualifyColumn('commentable_id'),
            $this->getKeyName()
        );
    }

    /**
     * @return mixed
     */
    public function commentsForCurrentUser()
    {
        $user = Auth::user();
        if ($user === null) {
            return null;
        }

        return $this->commentsForUser($user);
    }

    /**
     * @return mixed
     */
    public function commentsForUser(User $user)
    {
        return $this->comments()->where(
            function (Builder $query) use ($user): void {
                $query->where('private', 0);
                $query->orWhere('user_id', $user->id);
            }
        );
    }
}
