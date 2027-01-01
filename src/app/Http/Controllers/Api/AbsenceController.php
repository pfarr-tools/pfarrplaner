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
use App\Mail\Absence\AbsenceApproved;
use App\Mail\Absence\AbsenceChecked;
use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Workflows\AbsenceState;
use App\Workflows\AbsenceTransitionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use OpenApi\Attributes as OA;

/**
 * API-Controller für Abwesenheiten im Genehmigungsworkflow.
 *
 * Bietet Endpunkte zum Prüfen und Genehmigen einer Abwesenheit sowie zum
 * Löschen ohne Kommentar. Prüfung und Genehmigung aktualisieren den
 * Workflow-Status und stellen die zugehörigen E-Mails in die Warteschlange.
 */
class AbsenceController extends Controller
{
    /**
     * Beschränkt alle Endpunkte auf Sanctum- bzw. Legacy-API-Token.
     *
     * @return void
     */
    public function __construct(private readonly AbsenceTransitionService $transitions)
    {
        $this->middleware('auth:sanctum,api');
    }

    /**
     * Force checked flag on absence to on
     *
     * @param  Absence  $absence  Absence
     * @return JsonResponse
     */
    #[OA\Post(
        path: '/absence/{absence}/set-checked',
        operationId: 'setAbsenceChecked',
        summary: 'Mark an absence as checked',
        tags: ['Absence'],
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        parameters: [new OA\Parameter(name: 'absence', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Updated absence', content: new OA\JsonContent(ref: '#/components/schemas/AbsenceWorkflowRecord')),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function setChecked(Absence $absence)
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $absence = $this->transitions->transition($absence, AbsenceState::CHECKED, $user);
        $absence->refresh();
        $absenceUser = $absence->user;
        abort_unless($absenceUser !== null, 404);
        Mail::to($absenceUser->vacationApprovers)->queue(new AbsenceChecked($absence));

        return response()->json($absence);
    }

    /**
     * Force approved flag on absence to on
     *
     * @param  Absence  $absence  Absence
     * @return JsonResponse
     */
    #[OA\Post(
        path: '/absence/{absence}/set-approved',
        operationId: 'absenceSetApproved',
        summary: 'Mark an absence as approved',
        tags: ['Absence'],
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        parameters: [new OA\Parameter(name: 'absence', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Updated absence', content: new OA\JsonContent(ref: '#/components/schemas/AbsenceWorkflowRecord')),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function setApproved(Absence $absence)
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $absence = $this->transitions->transition($absence, AbsenceState::APPROVED, $user);
        $absence->refresh();
        $absenceUser = $absence->user;
        abort_unless($absenceUser !== null, 404);
        Mail::to(
            collect([$absenceUser])
                ->merge($absenceUser->vacationAdmins)
                ->merge($absenceUser->vacationApprovers)
                ->reject(function (User $user) {
                    // filter out users without email address
                    return empty($user->email);
                })
        )
            ->queue(new AbsenceApproved($absence));

        return response()->json($absence);
    }

    /**
     * Delete absence without comment
     *
     * @return JsonResponse
     *
     * @throws \Exception
     */
    #[OA\Delete(
        path: '/absence/{absence}',
        operationId: 'absenceDestroy',
        summary: 'Delete an absence without comment',
        tags: ['Absence'],
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        parameters: [new OA\Parameter(name: 'absence', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Deleted'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function destroy(Absence $absence)
    {
        $absence->delete();

        return response()->json();
    }
}
