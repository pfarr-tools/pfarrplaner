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

use App\Actions\AbstractUpdateAction;
use App\Contracts\AdChannel\UpdatesAdChannels;
use App\Events\Models\AdChannel\UpdatedAdChannel;
use App\Models\Ads\AdChannel;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Ändert die Angaben eines bestehenden Werbekanals.
 *
 * Die Gemeindezuordnung und die Änderungsberechtigung werden geprüft, der Name
 * in einen URL-Schlüssel überführt und ein UpdatedAdChannel-Ereignis ausgelöst.
 */
class UpdateAdChannel extends AbstractUpdateAction implements UpdatesAdChannels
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
     * Update a tag
     *
     * @param  array<string, mixed>  $input
     * @return AdChannel
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function update(User $user, AdChannel $adChannel, array $input)
    {
        $city = $adChannel->city;
        abort_unless($city instanceof City, 404);
        $this->city = $city;
        Gate::forUser($user)->authorize('update', $adChannel);
        /** @var array{name: string, ...} $input */
        $input = Validator::make($input, AdChannel::$validationRules)->validateWithBag('updateAdChannel');
        $input['slug'] = Str::slug($input['name']);
        $adChannel->update($input);
        UpdatedAdChannel::dispatch($user, $adChannel);
        $this->messages = ['success' => 'Der Werbekanal wurde geändert.'];

        return $adChannel;
    }
}
