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

use App\HomeScreen\Tabs\HomeScreenTabFactory;
use App\Http\Controllers\Controller;
use App\Models\People\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

/**
 * API-Controller für die Reiter des Startbildschirms.
 *
 * Liefert Inhalte und Einträge eines einzelnen konfigurierten Reiters für den
 * angemeldeten Benutzer; die Reiterkonfiguration stammt aus dessen Einstellungen.
 */
class TabController extends Controller
{
    /**
     * Erfordert ein Sanctum- bzw. Legacy-API-Token für alle Endpunkte.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth:sanctum,api');
    }

    /**
     * Retrieve data for a single tab
     *
     * @param  string  $tab  Tab key
     * @return JsonResponse|JsonResource
     */
    public function tab($tab)
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        /** @var array{tabs: array<int, array<string, mixed>>} $config */
        $config = $user->getSetting('homeScreenTabsConfig') ?? [];
        $tabIndex = filter_var($tab, FILTER_SANITIZE_NUMBER_INT);
        $tabInstance = HomeScreenTabFactory::getOne($config['tabs'][(int) $tabIndex], (int) $tabIndex);

        return $tabInstance instanceof JsonResource ? $tabInstance : response()->json(['data' => $tabInstance]);
    }

    /**
     * Retrieve item count for a single tab
     *
     * @param  string  $tab  Tab key
     * @return JsonResponse
     */
    public function tabCount($tab)
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        /** @var array{tabs: array<int, array<string, mixed>>} $config */
        $config = $user->getSetting('homeScreenTabsConfig') ?? [];
        $tabIndex = filter_var($tab, FILTER_SANITIZE_NUMBER_INT);

        return response()->json(['key' => $tab, 'count' => HomeScreenTabFactory::getCount($config['tabs'][(int) $tabIndex], (int) $tabIndex)]);
    }
}
