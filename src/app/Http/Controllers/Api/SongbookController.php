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

use App\Models\Liturgy\Songbook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles CRUD requests for Songbook records.
 *
 * @extends AbstractApiCRUDController<Songbook>
 */
class SongbookController extends AbstractApiCRUDController
{
    protected string $modelClass = Songbook::class;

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
     * Get a list of all songbooks
     *
     * @return JsonResponse
     */
    public function index(Request $request)
    {
        return response()->json(parent::index($request));
    }

    /**
     * Get default colors for songbooks
     *
     * @return JsonResponse
     */
    public function colors()
    {
        $data = [['name' => 'Ohne Abschnittsfarbe', 'id' => '']];
        /** @var array<string, string> $colors */
        $colors = config('colors.songbooks', []);
        foreach ($colors as $name => $color) {
            $data[] = ['name' => $name, 'id' => $color];
        }

        return response()->json($data);
    }
}
