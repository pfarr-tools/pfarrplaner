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

namespace App\Calendar\Projectors;

use App\Calendar\Contracts\CalendarProjector;
use App\Calendar\Data\CalendarEntryData;
use App\Calendar\Enums\CalendarEntryStatus;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Support\ReadsModelText;
use App\Models\Leave\Absence;
use Carbon\CarbonImmutable;

/**
 * Projiziert Abwesenheiten als ganztägige interne Kalendereinträge.
 */
class AbsenceProjector implements CalendarProjector
{
    use ReadsModelText;

    /**
     * Liefert den stabilen Quellalias des Projectors.
     */
    public function sourceType(): string
    {
        return 'absence';
    }

    /**
     * @return list<CalendarEntryData>
     */
    public function projectAll(): array
    {
        $entries = [];
        /** @var Absence $absence */
        foreach (Absence::query()->with(['user.cities', 'replacements.users'])->get() as $absence) {
            $entry = $this->projectModel($absence);
            if ($entry !== null) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * @return list<CalendarEntryData>
     */
    public function projectSource(string $sourceId): array
    {
        $absence = Absence::query()->with(['user.cities', 'replacements.users'])->find($sourceId);
        if (! $absence instanceof Absence) {
            return [];
        }
        $entry = $this->projectModel($absence);

        return $entry === null ? [] : [$entry];
    }

    /**
     * Übersetzt eine Abwesenheit in einen ganztägigen Kalendereintrag.
     */
    private function projectModel(Absence $absence): ?CalendarEntryData
    {
        $from = CarbonImmutable::instance($absence->from)->setTimezone('Europe/Berlin')->startOfDay();
        $to = CarbonImmutable::instance($absence->to)->setTimezone('Europe/Berlin')->startOfDay()->addDay();
        if ($to <= $from) {
            return null;
        }
        $title = $absence->reason !== null && $absence->reason !== '' ? $absence->reason : 'Abwesenheit';
        $participants = [];
        if ($absence->user !== null) {
            $participants[] = ['id' => $absence->user->id, 'role' => 'absent'];
        }
        foreach ($absence->replacements as $replacement) {
            foreach ($replacement->users as $user) {
                $participants[] = ['id' => $user->id, 'role' => 'replacement'];
            }
        }
        $cityIds = [];
        if ($absence->user !== null) {
            foreach ($absence->user->cities as $city) {
                $cityId = $city->id;
                if (is_int($cityId) || is_string($cityId)) {
                    $cityIds[] = $cityId;
                }
            }
        }

        return CalendarEntryData::fromArray([
            'source_type' => $this->sourceType(),
            'source_id' => (string) $absence->id,
            'source_key' => '',
            'type' => 'absence',
            'title' => $title.$absence->getReplacementTextAttribute(),
            'description' => 'Vertretungsregelung: '.$absence->getReplacementTextAttribute(),
            'location' => '',
            'starts_at' => $from,
            'ends_at' => $to,
            'all_day' => true,
            'timezone' => 'Europe/Berlin',
            'status' => CalendarEntryStatus::CONFIRMED,
            'busy' => true,
            'visibility' => CalendarEntryVisibility::PRIVATE,
            'categories' => ['Abwesenheit'],
            'metadata' => [
                'user_id' => $absence->user_id,
                'workflow_status' => $absence->workflow_status,
                'reason' => $absence->reason,
            ],
            'participants' => $participants,
            'city_ids' => array_values(array_unique($cityIds)),
            'location_ids' => [],
            'tag_ids' => [],
        ]);
    }
}
