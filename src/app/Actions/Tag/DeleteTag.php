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

namespace App\Actions\Tag;

use App\Actions\AbstractDeleteAction;
use App\Contracts\Tag\DeletesTags;
use App\Events\Models\Tag\DeletedTag;
use App\Models\People\User;
use App\Models\Tag;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht eine Kennzeichnung nach erfolgreicher Autorisierung.
 *
 * Das Entfernen aus der Datenbank wird von einem DeletedTag-Ereignis begleitet
 * und über eine Erfolgsmeldung für die Anzeige quittiert.
 */
class DeleteTag extends AbstractDeleteAction implements DeletesTags
{
    /**
     * Get return route
     */
    public function redirectTo(): string
    {
        return route('admin.tags.index');
    }

    /**
     * Delete a tag
     *
     * @return Tag|bool|null
     *
     * @throws AuthorizationException
     */
    public function delete(User $user, Tag $tag)
    {
        Gate::forUser($user)->authorize('delete', $tag);
        DeletedTag::dispatch($user, $tag);
        $this->messages = ['success' => 'Die Kennzeichnung wurde gelöscht.'];

        return $tag->delete();

    }
}
