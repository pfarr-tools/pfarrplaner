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

use App\Contracts\Psalm\CreatesPsalms;
use App\Contracts\Psalm\UpdatesPsalms;
use App\Models\Liturgy\Psalm;
use App\Models\People\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles CRUD requests for Psalm records.
 *
 * @extends AbstractApiCRUDController<Psalm>
 */
class PsalmController extends AbstractApiCRUDController
{
    protected string $modelClass = Psalm::class;

    /**
     * PsalmController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:sanctum,api');
    }

    /**
     * Liefert die Psalmenliste des angemeldeten Benutzers.
     *
     * @param  Request  $request  Anfrage mit dem angemeldeten Benutzer.
     * @return JsonResponse Psalmenliste.
     */
    public function index(Request $request)
    {
        return response()->json(parent::index($request));
    }

    /**
     * Legt einen Psalm an und liefert ihn mit der vollständigen Psalmenliste.
     *
     * Der Psalm wird über die Creating-Action des Modells erstellt. Die
     * Eingaben werden nicht zusätzlich validiert, sondern unverändert an die
     * Action weitergegeben.
     *
     * @param  Request  $request  Anfrage mit den Psalmfeldern und dem Benutzer.
     * @return JsonResponse Neuer Psalm und alle Psalmen.
     */
    public function store(Request $request)
    {
        /** @var CreatesPsalms $creator */
        $creator = app(($this->modelClass)::getContractName('create'));
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $input */
        $input = $request->all();
        $psalm = $creator->create($user, $input);
        $psalms = Psalm::all();

        return response()->json(compact('psalm', 'psalms'));
    }

    /**
     * Aktualisiert einen Psalm und liefert ihn mit der vollständigen Liste.
     *
     * Der Psalm wird anhand der Anfrage und der Modell-ID ermittelt; die
     * Änderung erfolgt über die zugehörige Update-Action. Nach dem Speichern
     * wird das Modell neu geladen.
     *
     * @param  Request  $request  Anfrage mit den geänderten Psalmfeldern.
     * @param  mixed  $modelId  ID des zu aktualisierenden Psalms.
     * @return JsonResponse Aktualisierter Psalm und alle Psalmen.
     */
    public function update(Request $request, $modelId)
    {
        $psalm = $this->getSingleModel($request, $modelId);
        /** @var UpdatesPsalms $updater */
        $updater = $psalm->getContractedAction('update');
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $input */
        $input = $request->all();
        $psalm = $updater->update($user, $psalm, $input);
        $psalm->refresh();
        $psalms = Psalm::all();

        return response()->json(compact('psalm', 'psalms'));
    }
}
