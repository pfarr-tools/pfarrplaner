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

namespace App\Actions\Comment;

use App\Actions\AbstractDeleteAction;
use App\Contracts\Comment\DeletesComments;
use App\Events\Models\Comment\DeletedComment;
use App\Models\Comment;
use App\Models\People\User;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht einen Kommentar nach erfolgreicher Autorisierung.
 *
 * Das Entfernen aus der Datenbank wird von einem DeletedComment-Ereignis
 * begleitet und über eine Erfolgsmeldung für die Anzeige quittiert.
 */
class DeleteComment extends AbstractDeleteAction implements DeletesComments
{
    use ResolvesCommentOwnership;

    /**
     * Gibt keine eigene Zielroute zurück.
     *
     * Die Weiterleitung erfolgt über den Kontext des kommentierten
     * Gottesdienstes.
     */
    public function redirectTo(): string
    {
        return '';
    }

    /**
     * Löscht den übergebenen Kommentar.
     *
     * @param  User  $user  Benutzer, dessen Löschberechtigung geprüft wird.
     * @param  Comment  $comment  Zu löschender Kommentar.
     * @return bool|null Ergebnis des Datenbanklöschvorgangs.
     */
    public function delete(User $user, Comment $comment): ?bool
    {
        Gate::forUser($user)->authorize('delete', $comment);

        $result = $comment->delete();
        DeletedComment::dispatch($user, $comment);
        $this->messages = ['success' => 'Der Kommentar wurde gelöscht.'];

        return $result;
    }
}
