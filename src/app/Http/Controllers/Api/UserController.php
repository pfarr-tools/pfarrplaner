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

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\People\ListedPerson;
use App\Models\People\Team;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use OpenApi\Attributes as OA;

/**
 * Provides API endpoints for user and people administration.
 */
class UserController extends Controller
{
    /**
     * Apply authentication middleware to all actions.
     */
    public function __construct()
    {
        $this->middleware('auth:sanctum,api');
    }

    /**
     * Get all people records for PeopleSelect
     *
     * @return JsonResponse
     */
    #[OA\Get(
        path: '/people/select',
        operationId: 'peopleSelect',
        summary: 'Visible people and teams for selectors',
        tags: ['People'],
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        responses: [
            new OA\Response(response: 200, description: 'People and teams', content: new OA\JsonContent(ref: '#/components/schemas/PeopleSelectResponse')),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function select()
    {
        $actor = Auth::user();
        abort_unless($actor instanceof User, 401);
        $users = ListedPerson::select(['id', 'first_name', 'last_name', 'title'])
            ->visibleFor($actor)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
        $teams = Team::with('users')->get();

        return response()->json(compact('users', 'teams'));
    }

    /**
     * Search for people to add from other cities
     *
     * @param  string  $searchString  Search string for the person's name.
     */
    #[OA\Post(
        path: '/people/search/{searchString}',
        operationId: 'peopleSearch',
        summary: 'Search visible people by name',
        tags: ['People'],
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        parameters: [new OA\Parameter(name: 'searchString', in: 'path', required: true, schema: new OA\Schema(type: 'string'))],
        responses: [
            new OA\Response(response: 200, description: 'Matching people', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: '#/components/schemas/ListedPerson'))),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function search(string $searchString): JsonResponse
    {
        $actor = Auth::user();
        abort_unless($actor instanceof User, 401);
        if (empty($searchString)) {
            return response()->json([]);
        }
        $nameExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "TRIM(first_name || ' ' || last_name)"
            : "TRIM(CONCAT(first_name, ' ', last_name))";

        $users = User::with('cityScopes')
            ->whereRaw($nameExpression.' LIKE ?', ['%'.$searchString.'%'])
            ->whereDoesntHave('cityScopes', function (Builder $q) use ($actor) {
                return $q->whereIn('city_id', $actor->cities->pluck('id'));
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        return response()->json($users);
    }

    /**
     * Find a person with a matching email address.
     *
     * @param  Request  $request  Request containing the email address.
     * @return JsonResponse Matching person or null.
     */
    #[OA\Post(
        path: '/people/email',
        operationId: 'peopleEmail',
        summary: 'Find a person by email address',
        tags: ['People'],
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['email'], properties: [
            new OA\Property(property: 'email', type: 'string', format: 'email'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Matching person or null', content: new OA\JsonContent(ref: '#/components/schemas/PeopleEmailResponse')),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function email(Request $request)
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $person = User::with('cityScopes')
            ->whereRaw('LOWER(email) = LOWER(?)', [$validated['email']])
            ->first();

        return response()->json(['person' => $person]);
    }

    /**
     * Activate a user within a certain city scope
     */
    #[OA\Post(
        path: '/people/activate/{user}/{city}',
        operationId: 'peopleActivate',
        summary: 'Activate a person in a city scope',
        tags: ['People'],
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        parameters: [
            new OA\Parameter(name: 'user', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'city', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Activation result', content: new OA\JsonContent(type: 'boolean')),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function activate(User $user, City $city): JsonResponse
    {
        Gate::authorize('create', User::class);
        $actor = Auth::user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('activateInCity', [User::class, $city]);
        $user->cityScopes()->syncWithoutDetaching([$city->id]);

        return response()->json(true);
    }
}
