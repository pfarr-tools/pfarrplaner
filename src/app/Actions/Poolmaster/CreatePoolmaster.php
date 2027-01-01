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

namespace App\Actions\Poolmaster;

use App\Actions\AbstractCreateAction;
use App\Architecture\ModuleRegistry;
use App\Contracts\Poolmaster\CreatesPoolmasters;
use App\Events\Models\Poolmaster\CreatedPoolmaster;
use App\Models\Leave\Poolmaster;
use App\Models\People\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Legt eine Poolverantwortlichkeit nach Validierung und Autorisierung an.
 */
class CreatePoolmaster extends AbstractCreateAction implements CreatesPoolmasters
{
    /**
     * @param  array<string, mixed>  $input
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function create(User $user, array $input): Poolmaster
    {
        Gate::forUser($user)->authorize('create', Poolmaster::class);
        /** @var array<string, mixed> $input Validierte Eingabedaten. */
        $input = Validator::make($input, app(ModuleRegistry::class)->validationRulesFor(Poolmaster::class))->validateWithBag('createPoolmaster');
        $poolmaster = Poolmaster::create($input);
        CreatedPoolmaster::dispatch($user, $poolmaster);

        return $poolmaster;
    }
}
