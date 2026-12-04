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

use App\Models\Comment;
use App\Models\People\User;
use App\Models\Service;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Regelt Kommentare über die Bearbeitungsrechte am kommentierten Gottesdienst.
 *
 * Kommentare an Objekten ohne Gottesdienstbezug werden abgelehnt.
 */
class CommentPolicy
{
    use HandlesAuthorization;

    /**
     * Erlaubt einen Kommentar, wenn der Benutzer den zugehörigen Gottesdienst bearbeiten darf.
     *
     * Der Eigentümer kann selbst ein Gottesdienst oder ein Objekt mit einer service-Eigenschaft sein.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  mixed  $owner  Kommentiertes Objekt oder Gottesdienst
     * @return bool true bei ermittelbarem und bearbeitbarem Gottesdienst
     */
    public function create(User $user, mixed $owner): bool
    {
        $service = $this->resolveOwningService($owner);

        return $service !== null ? $user->can('update', $service) : false;
    }

    /**
     * Erlaubt das Löschen eines Kommentars über die Bearbeitungsrechte am Gottesdienst des kommentierten Objekts.
     *
     * @param  User  $user  Anfragender Benutzer
     * @param  Comment  $comment  Zu löschender Kommentar
     * @return bool true bei ermittelbarem und bearbeitbarem Gottesdienst
     */
    public function delete(User $user, Comment $comment): bool
    {
        $service = $this->resolveOwningService($comment->commentable);

        return $service !== null ? $user->can('update', $service) : false;
    }

    /**
     * Ermittelt den Gottesdienst, zu dem ein kommentiertes Objekt gehört.
     *
     * @param  mixed  $owner  Gottesdienst oder Objekt mit einer service-Eigenschaft
     * @return Service|null Gefundener Gottesdienst oder null ohne Gottesdienstbezug
     */
    protected function resolveOwningService(mixed $owner): ?Service
    {
        if ($owner instanceof Service) {
            return $owner;
        }

        if (! is_object($owner)) {
            return null;
        }

        $service = $owner->service ?? null;

        return $service instanceof Service ? $service : null;
    }
}
