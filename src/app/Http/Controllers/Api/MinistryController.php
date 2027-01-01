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
use App\Services\MinistryService;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

/**
 * API-Controller für den Katalog der Dienste (Ministries).
 *
 * Liefert die konfigurierten Dienstkategorien für die Gottesdienstplanung.
 */
class MinistryController extends Controller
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
     * Get a list of all ministries
     *
     * @return JsonResponse
     */
    #[OA\Get(
        path: '/ministries/list',
        operationId: 'ministriesList',
        summary: 'List configured ministry categories',
        tags: ['Ministries'],
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Ministry options', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: '#/components/schemas/MinistryOption'))),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function list()
    {
        $ministries = [];
        foreach (MinistryService::all() as $ministry) {
            $ministries[] = ['category' => $ministry];
        }

        return response()->json($ministries);
    }
}
