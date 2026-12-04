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

use App\Actions\AbstractCreateAction;
use App\Contracts\Tag\CreatesTags;
use App\Events\Models\Tag\CreatedTag;
use App\Models\People\User;
use App\Models\Tag;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Legt eine neue Kennzeichnung an.
 *
 * Die Anlege-Berechtigung wird geprüft, die Eingaben validiert und ein leerer
 * Code aus dem Namen erzeugt. Nach dem Speichern wird ein CreatedTag-Ereignis
 * ausgelöst.
 */
class CreateTag extends AbstractCreateAction implements CreatesTags
{
    /**
     * Get the return route
     */
    public function redirectTo(): string
    {
        return route('admin.tags.index');
    }

    /**
     * Create a new tag
     *
     * @param  array<string, mixed>  $input
     * @return Tag
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function create(User $user, array $input)
    {
        Gate::forUser($user)->authorize('create', Tag::class);
        /** @var array{name: string, ...} $input */
        $input = Validator::make($input, Tag::$validationRules)->validateWithBag('createTag');
        if (empty($input['code'] ?? '')) {
            $input['code'] = Str::slug($input['name']);
        }
        $tag = Tag::create($input);
        CreatedTag::dispatch($user, $tag);
        $this->messages = ['success' => 'Die neue Kennzeichnung wurde gespeichert.'];

        return $tag;

    }
}
