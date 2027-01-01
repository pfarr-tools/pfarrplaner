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

use App\Calendar\Services\RecurrenceExceptionService;
use App\Http\Controllers\Controller;
use App\Models\Calendar\ServiceRecurrenceException;
use App\Models\People\User;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use OpenApi\Attributes as OA;

/**
 * Verwaltet dauerhafte Ausnahmen einzelner Vorkommen einer Terminserie.
 */
class RecurrenceExceptionController extends Controller
{
    /**
     * Erzwingt eine authentifizierte API-Anfrage.
     */
    public function __construct()
    {
        $this->middleware('auth:sanctum,api');
    }

    /**
     * Liefert die Ausnahmen eines Gottesdiensts.
     */
    #[OA\Get(
        path: '/service/{service}/recurrence-exceptions',
        tags: ['Service'],
        summary: 'List durable recurrence exceptions',
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        parameters: [new OA\Parameter(name: 'service', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Recurrence exceptions', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(type: 'object')),
            ])),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ],
    )]
    public function index(Request $request, Service $service): JsonResponse
    {
        $this->authorizeService($request, $service);
        $items = $service->recurrenceExceptions()->orderBy('original_starts_at')->get()->map(
            fn (ServiceRecurrenceException $exception): array => $this->resource($exception),
        )->values()->all();

        return response()->json(['data' => $items]);
    }

    /**
     * Legt eine dauerhafte Ausnahme an.
     */
    #[OA\Post(
        path: '/service/{service}/recurrence-exceptions',
        tags: ['Service'],
        summary: 'Create a durable recurrence exception',
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        parameters: [new OA\Parameter(name: 'service', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['kind'], properties: [
            new OA\Property(property: 'kind', type: 'string', enum: ['cancel', 'move', 'override', 'add']),
            new OA\Property(property: 'original_starts_at', type: 'string', format: 'date-time', nullable: true),
            new OA\Property(property: 'starts_at', type: 'string', format: 'date-time', nullable: true),
            new OA\Property(property: 'ends_at', type: 'string', format: 'date-time', nullable: true),
            new OA\Property(property: 'overrides', type: 'object', nullable: true),
            new OA\Property(property: 'note', type: 'string', nullable: true),
        ])),
        responses: [
            new OA\Response(response: 201, description: 'Created exception', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'object'),
            ])),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error'),
        ],
    )]
    public function store(Request $request, Service $service, RecurrenceExceptionService $exceptions): JsonResponse
    {
        $this->authorizeService($request, $service);
        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'kind' => ['required', 'string', 'in:cancel,move,override,add'],
            'original_starts_at' => ['nullable', 'date'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'overrides' => ['nullable', 'array'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $kind = $validated['kind'] ?? null;
        if (! is_string($kind) || ! in_array($kind, ['cancel', 'move', 'override', 'add'], true)) {
            abort(422, 'Ungültige Ausnahmeart.');
        }
        $note = isset($validated['note']) && is_string($validated['note']) ? $validated['note'] : null;
        $rawOverrides = isset($validated['overrides']) && is_array($validated['overrides']) ? $validated['overrides'] : [];
        $overrides = [];
        foreach ($rawOverrides as $key => $value) {
            if (is_string($key)) {
                $overrides[$key] = $value;
            }
        }
        $original = isset($validated['original_starts_at']) && is_string($validated['original_starts_at'])
            ? CarbonImmutable::parse($validated['original_starts_at'])->utc()
            : null;
        $starts = isset($validated['starts_at']) && is_string($validated['starts_at'])
            ? CarbonImmutable::parse($validated['starts_at'])->utc()
            : null;
        $ends = isset($validated['ends_at']) && is_string($validated['ends_at'])
            ? CarbonImmutable::parse($validated['ends_at'])->utc()
            : null;

        if ($kind === 'cancel') {
            if ($original === null) {
                abort(422, 'original_starts_at ist erforderlich.');
            }
            $exception = $exceptions->cancelOccurrence($service, $original, $ends, $note);
        } elseif ($kind === 'move') {
            if ($original === null || $starts === null) {
                abort(422, 'original_starts_at und starts_at sind erforderlich.');
            }
            $exception = $exceptions->moveOccurrence($service, $original, $starts, $ends, $note);
        } elseif ($kind === 'override') {
            if ($original === null) {
                abort(422, 'original_starts_at ist erforderlich.');
            }
            $exception = $exceptions->overrideOccurrence($service, $original, $overrides, $note);
        } else {
            if ($starts === null) {
                abort(422, 'starts_at ist erforderlich.');
            }
            $exception = $exceptions->addOccurrence($service, $starts, $ends ?? $starts->addHour(), $note);
        }

        return response()->json(['data' => $this->resource($exception)], 201);
    }

    /**
     * Entfernt eine dauerhafte Ausnahme.
     */
    #[OA\Delete(
        path: '/service/{service}/recurrence-exceptions/{exception}',
        tags: ['Service'],
        summary: 'Delete a durable recurrence exception',
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        parameters: [
            new OA\Parameter(name: 'service', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'exception', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Deleted'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
        ],
    )]
    public function destroy(Request $request, Service $service, int|string $exception): JsonResponse
    {
        $this->authorizeService($request, $service);
        $model = ServiceRecurrenceException::query()
            ->where('service_id', $service->getKey())
            ->whereKey($exception)
            ->firstOrFail();
        $model->delete();

        return response()->json([], 204);
    }

    /**
     * Prüft die Update-Berechtigung am Gottesdienst.
     */
    private function authorizeService(Request $request, Service $service): void
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::forUser($user)->authorize('update', $service);
    }

    /**
     * Serialisiert eine Serienausnahme.
     *
     * @return array<string, mixed>
     */
    private function resource(ServiceRecurrenceException $exception): array
    {
        return [
            'id' => $exception->getKey(),
            'service_id' => $exception->service_id,
            'kind' => $exception->kind,
            'original_starts_at' => $exception->original_starts_at?->toIso8601String(),
            'original_ends_at' => $exception->original_ends_at?->toIso8601String(),
            'starts_at' => $exception->starts_at?->toIso8601String(),
            'ends_at' => $exception->ends_at?->toIso8601String(),
            'overrides' => $exception->overrides ?? [],
            'note' => $exception->note,
        ];
    }
}
