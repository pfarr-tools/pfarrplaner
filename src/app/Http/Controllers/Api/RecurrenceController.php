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
 */

namespace App\Http\Controllers\Api;

use App\Calendar\Data\RecurrenceOccurrence;
use App\Calendar\Services\RecurrenceService;
use App\Http\Controllers\Controller;
use App\Models\People\User;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use OpenApi\Attributes as OA;
use Throwable;

/**
 * Liefert eine Vorschau der Serienexpansion inklusive Abdeckungswarnungen.
 */
class RecurrenceController extends Controller
{
    /**
     * Erzwingt eine authentifizierte API-Anfrage.
     */
    public function __construct()
    {
        $this->middleware('auth:sanctum,api');
    }

    /**
     * Expandiert die übermittelten Serienparameter, ohne den Gottesdienst zu speichern.
     */
    #[OA\Post(
        path: '/service/{service}/recurrence-preview',
        tags: ['Service'],
        summary: 'Preview recurrence occurrences and holiday coverage warnings',
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        parameters: [new OA\Parameter(name: 'service', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'rrule', type: 'string', nullable: true),
            new OA\Property(property: 'date', type: 'string', format: 'date-time', nullable: true),
            new OA\Property(property: 'end', type: 'string', format: 'date-time', nullable: true),
            new OA\Property(property: 'is_allday', type: 'boolean', nullable: true),
            new OA\Property(property: 'exclude_school_holidays', type: 'boolean', nullable: true),
            new OA\Property(property: 'exclude_public_holidays', type: 'boolean', nullable: true),
            new OA\Property(property: 'school_holiday_state', type: 'string', nullable: true),
            new OA\Property(property: 'from', type: 'string', format: 'date-time', nullable: true),
            new OA\Property(property: 'to', type: 'string', format: 'date-time', nullable: true),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Occurrences, coverage flag and warnings', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'service_id', type: 'integer'),
                new OA\Property(property: 'coverage_complete', type: 'boolean'),
                new OA\Property(property: 'warnings', type: 'array', items: new OA\Items(type: 'string')),
                new OA\Property(property: 'occurrences', type: 'array', items: new OA\Items(type: 'object')),
            ])),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Invalid recurrence parameters'),
        ],
    )]
    public function preview(Request $request, Service $service, RecurrenceService $recurrences): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::forUser($user)->authorize('update', $service);

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'rrule' => ['nullable', 'string'],
            'date' => ['nullable', 'date'],
            'end' => ['nullable', 'date'],
            'is_allday' => ['nullable', 'boolean'],
            'exclude_school_holidays' => ['nullable', 'boolean'],
            'exclude_public_holidays' => ['nullable', 'boolean'],
            'school_holiday_state' => ['nullable', 'string', 'max:8'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        $preview = clone $service;
        $preview->fill(array_intersect_key($validated, array_flip([
            'rrule',
            'date',
            'end',
            'is_allday',
            'exclude_school_holidays',
            'exclude_public_holidays',
            'school_holiday_state',
        ])));
        $from = null;
        $to = null;
        try {
            if (isset($validated['from']) && is_string($validated['from'])) {
                $from = CarbonImmutable::parse($validated['from'], 'Europe/Berlin')->utc();
            }
            if (isset($validated['to']) && is_string($validated['to'])) {
                $to = CarbonImmutable::parse($validated['to'], 'Europe/Berlin')->utc();
            }
        } catch (Throwable) {
            abort(422, 'Ungültiger Vorschauzeitraum.');
        }
        $result = $recurrences->expand($preview, $from, $to, 500);

        return response()->json([
            'service_id' => $service->getKey(),
            'coverage_complete' => $result->coverageComplete,
            'warnings' => $result->warnings,
            'occurrences' => array_map(
                static fn (RecurrenceOccurrence $occurrence): array => [
                    'recurrence_id' => $occurrence->recurrenceId,
                    'original_starts_at' => $occurrence->originalStartsAt->toIso8601String(),
                    'original_ends_at' => $occurrence->originalEndsAt->toIso8601String(),
                    'starts_at' => $occurrence->startsAt->toIso8601String(),
                    'ends_at' => $occurrence->endsAt->toIso8601String(),
                    'all_day' => $occurrence->allDay,
                    'is_exception' => $occurrence->isException,
                    'is_explicit_addition' => $occurrence->isExplicitAddition,
                    'overrides' => $occurrence->overrides,
                ],
                $result->occurrences,
            ),
        ]);
    }
}
