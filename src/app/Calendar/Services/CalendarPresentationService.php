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

namespace App\Calendar\Services;

use App\Calendar\Contracts\CalendarAccessEvaluator;
use App\Calendar\Data\CalendarAccessContext;
use App\Models\Calendar\CalendarEntry;
use App\Models\People\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Bereitet autorisierte Kalendereinträge für öffentliche und interne Ausgaben auf.
 */
class CalendarPresentationService
{
    /**
     * Injiziert den Autorisierungsservice für die Sichtbarkeitsprüfung.
     */
    public function __construct(private readonly CalendarAccessEvaluator $access) {}

    /**
     * Liefert die Darstellung eines Eintrags im angegebenen Zugriffskontext.
     *
     * @return array<string, mixed>
     */
    public function present(CalendarEntry $entry, CalendarAccessContext $context): array
    {
        if (! $this->access->canView($entry, $context)) {
            return [];
        }
        $entry->loadMissing(['users', 'cities', 'locations', 'tags']);
        $presentation = [
            'id' => $entry->id,
            'uuid' => $entry->uuid,
            'type' => $entry->type,
            'title' => $entry->title,
            'description' => $entry->description ?? '',
            'location' => $entry->location ?? '',
            'starts_at' => $entry->starts_at->copy()->utc()->toIso8601String(),
            'ends_at' => $entry->ends_at->copy()->utc()->toIso8601String(),
            'all_day' => $entry->all_day,
            'timezone' => $entry->timezone,
            'status' => $entry->status->value,
            'busy' => $entry->busy,
            'visibility' => $entry->visibility->value,
            'categories' => $entry->categories ?? [],
        ];
        if (! $context->authenticated) {
            return $presentation;
        }
        $presentation['metadata'] = $entry->metadata ?? [];
        $presentation['series_uuid'] = $entry->series_uuid;
        $presentation['recurrence_id'] = $entry->recurrence_id;
        $presentation['is_exception'] = (bool) $entry->is_exception;
        $presentation['participants'] = $entry->users->map(static function (mixed $user): array {
            /** @var User $user */
            $pivot = $user->getRelation('pivot');

            return [
                'id' => $user->id,
                'role' => $pivot instanceof Pivot
                    ? $pivot->getAttribute('role') : 'participant',
            ];
        })->values()->all();
        $presentation['city_ids'] = $entry->cities->pluck('id')->values()->all();
        $presentation['location_ids'] = $entry->locations->pluck('id')->values()->all();
        $presentation['tag_ids'] = $entry->tags->pluck('id')->values()->all();

        return $presentation;
    }

    /**
     * Bereitet eine Liste autorisierter Einträge für die Ausgabe auf.
     *
     * @param  Collection<int, CalendarEntry>  $entries  Autorisierte Einträge.
     * @return list<array<string, mixed>>
     */
    public function presentMany(Collection $entries, CalendarAccessContext $context): array
    {
        $result = [];
        foreach ($entries as $entry) {
            $presentation = $this->present($entry, $context);
            if ($presentation !== []) {
                $result[] = $presentation;
            }
        }

        return $result;
    }
}
