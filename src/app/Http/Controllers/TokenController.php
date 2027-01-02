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

namespace App\Http\Controllers;

use App\GraphQL\Auth\GraphqlScope;
use App\Models\People\User;
use App\Services\DocumentDownloadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;

/** Controller for API token management. */
class TokenController extends Controller
{
    /**
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Render the token overview for the authenticated user.
     *
     * @return Response Inertia response with the user's tokens.
     */
    public function index(): Response
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('update', $user);
        $tokens = $user->tokens;
        $token = null;
        $availableScopes = GraphqlScope::descriptions();

        return Inertia::render('tokens', compact('tokens', 'token', 'availableScopes'));
    }

    /**
     * Create a new personal access token from the validated request.
     *
     * @param  Request  $request  Request containing the token title and optional scopes.
     * @return Response Inertia response with the new token and all tokens.
     */
    public function create(Request $request): Response
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('update', $user);
        $requestedType = $request->input('token_type', 'graphql');
        $tokenType = is_string($requestedType) && $requestedType === 'general' ? 'general' : 'graphql';
        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'title' => 'required|string|max:191',
            'token_type' => ['nullable', 'string', Rule::in(['graphql', 'general'])],
            'scopes' => $tokenType === 'general' ? ['nullable', 'array'] : ['required', 'array', 'min:1'],
            'scopes.*' => ['string', Rule::in(GraphqlScope::values())],
        ]);
        $title = is_string($validated['title'] ?? null) ? $validated['title'] : '';
        $abilities = ['*'];
        if ($tokenType !== 'general') {
            $scopes = [];
            $rawScopes = $validated['scopes'];
            if (is_array($rawScopes)) {
                foreach ($rawScopes as $scope) {
                    if (is_string($scope) && GraphqlScope::tryFrom($scope) !== null) {
                        $scopes[] = $scope;
                    }
                }
            }
            if ($scopes === []) {
                throw ValidationException::withMessages([
                    'scopes' => 'Mindestens ein Lesescope ist erforderlich.',
                ]);
            }
            $abilities = array_values(array_unique($scopes));
        }
        $token = $user->createToken($title, $abilities);
        $tokens = $user->tokens;
        $availableScopes = GraphqlScope::descriptions();

        return Inertia::render('tokens', compact('tokens', 'token', 'availableScopes'));
    }

    /**
     * Delete the given personal access token.
     *
     * @param  Request  $request  Incoming request.
     * @param  PersonalAccessToken  $token  Token to delete.
     * @return RedirectResponse Redirect to the token overview.
     */
    public function destroy(Request $request, PersonalAccessToken $token): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('update', $user);
        $ownedToken = $user->tokens()->whereKey($token->getKey())->first();
        abort_unless($ownedToken instanceof PersonalAccessToken, 404);
        $tokenId = $ownedToken->getKey();
        $ownedToken->delete();
        if (is_int($tokenId) || is_string($tokenId)) {
            app(DocumentDownloadService::class)->revokeForPersonalToken($tokenId);
        }

        return redirect()->route('tokens.index');
    }
}
