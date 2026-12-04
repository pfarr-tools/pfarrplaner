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

use App\Models\People\User;
use App\Services\InterstitialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Controller für einmalige Hinweise (Interstitials) im Startbildschirm.
 *
 * Speichert die Reaktion des angemeldeten Benutzers auf einen konfigurierten
 * Hinweis und antwortet je nach Inertia-Anfrage mit Redirect oder JSON.
 */
class InterstitialController extends Controller
{
    /**
     * Erfordert einen angemeldeten Benutzer für alle Endpunkte.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Store the current user's response for a configured interstitial.
     *
     * @return JsonResponse|RedirectResponse
     */
    public function update(Request $request, InterstitialService $interstitialService, string $key)
    {
        /** @var array{action: string} $data */
        $data = $request->validate([
            'action' => 'required|string|in:'.implode(',', [
                InterstitialService::ACTION_DISMISS,
                InterstitialService::ACTION_LATER,
            ]),
        ]);

        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $result = $interstitialService->remember($user, $key, $data['action']);

        if (($request->header('x-inertia') ?? '') !== '') {
            return redirect()->back();
        }

        return response()->json($result, 200);
    }
}
