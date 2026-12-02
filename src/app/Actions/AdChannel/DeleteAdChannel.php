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

namespace App\Actions\AdChannel;

use App\Actions\AbstractDeleteAction;
use App\Contracts\AdChannel\DeletesAdChannels;
use App\Events\Models\AdChannel\DeletedAdChannel;
use App\Models\Ads\AdChannel;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Löscht einen Werbekanal einer Kirchengemeinde.
 *
 * Die Gemeindezuordnung wird geprüft, die Löschberechtigung des Benutzers
 * autorisiert und ein DeletedAdChannel-Ereignis ausgelöst.
 */
class DeleteAdChannel extends AbstractDeleteAction implements DeletesAdChannels
{
    /** @var City */
    protected $city;

    /**
     * Gibt die Bearbeitungsseite der Kirchengemeinde mit dem Reiter für Werbekanäle zurück.
     */
    public function redirectTo(): string
    {
        return route('admin.city.edit', ['modelId' => $this->city->id, 'tab' => 'ads']);
    }

    /**
     * Delete a tag
     *
     * @return AdChannel|bool|null
     *
     * @throws AuthorizationException
     */
    public function delete(User $user, AdChannel $adChannel)
    {
        $city = $adChannel->city;
        abort_unless($city instanceof City, 404);
        $this->city = $city;
        Gate::forUser($user)->authorize('delete', $adChannel);
        DeletedAdChannel::dispatch($user, $adChannel);
        $this->messages = ['success' => 'Der Werbekanal wurde gelöscht.'];

        return $adChannel->delete();

    }
}
