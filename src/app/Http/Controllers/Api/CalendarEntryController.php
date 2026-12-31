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

use App\Calendar\Data\CalendarQuery;
use App\Calendar\Services\CalendarAccessService;
use App\Calendar\Services\CalendarPresentationService;
use App\Calendar\Services\CalendarQueryService;
use App\Http\Controllers\Controller;
use App\Models\People\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Liefert autorisierte Einträge aus dem zentralen Calendar Read Model.
 */
class CalendarEntryController extends Controller
{
    /**
     * Erzwingt eine authentifizierte API-Anfrage.
     */
    public function __construct()
    {
        $this->middleware('auth:sanctum,api');
    }

    /**
     * Query calendar entries for an explicit time range.
     */
    public function index(
        Request $request,
        CalendarAccessService $access,
        CalendarQueryService $queries,
        CalendarPresentationService $presentation,
    ): JsonResponse {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after:from'],
            'types' => ['nullable'],
            'source_types' => ['nullable'],
            'city_ids' => ['nullable'],
            'user_ids' => ['nullable'],
            'tag_ids' => ['nullable'],
            'busy' => ['nullable', 'boolean'],
        ]);
        $from = $validated['from'] ?? null;
        $to = $validated['to'] ?? null;
        abort_unless(is_string($from) && is_string($to), 422, 'Ungültiger Zeitraum.');

        try {
            $start = CarbonImmutable::parse($from, 'Europe/Berlin')->utc();
            $end = CarbonImmutable::parse($to, 'Europe/Berlin')->utc();
        } catch (Throwable) {
            abort(422, 'Ungültiger Zeitraum.');
        }
        abort_if($start->diffInDays($end) > 366, 422, 'Der angefragte Zeitraum ist zu groß.');

        $query = new CalendarQuery(
            start: $start,
            end: $end,
            types: $this->listFilter($validated['types'] ?? null),
            sourceTypes: $this->listFilter($validated['source_types'] ?? null),
            cityIds: $this->idFilter($validated['city_ids'] ?? null),
            userIds: $this->idFilter($validated['user_ids'] ?? null),
            tagIds: $this->idFilter($validated['tag_ids'] ?? null),
            busy: isset($validated['busy']) ? (bool) $validated['busy'] : null,
        );
        $context = $access->forUser($user);
        $entries = $queries->query($query, $context);

        return response()->json([
            'data' => $presentation->presentMany($entries, $context),
        ]);
    }

    /**
     * @return list<string>|null
     */
    private function listFilter(mixed $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_array($value)) {
            $raw = $value;
        } elseif (is_string($value)) {
            $raw = explode(',', $value);
        } else {
            return null;
        }
        $items = array_values(array_filter(
            $raw,
            static fn (mixed $item): bool => is_string($item) && trim($item) !== '',
        ));

        return $items === [] ? null : array_map('trim', $items);
    }

    /**
     * @return list<int|string>|null
     */
    private function idFilter(mixed $value): ?array
    {
        $items = $this->listFilter($value);
        if ($items === null) {
            return null;
        }
        $ids = [];
        foreach ($items as $item) {
            if (is_numeric($item)) {
                $ids[] = (int) $item;
            }
        }

        return $ids === [] ? null : $ids;
    }
}
