<?php

namespace App\Services;

use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Models\Places\City;
use App\Tools\StringTool;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

/**
 * Prepare privacy-limited absence data for the undertaker PDF export.
 *
 * @phpstan-type ExportContact array{name: string, office: string, phone: string, email: string}
 * @phpstan-type ExportSegment array{period: string, contacts: list<ExportContact>}
 * @phpstan-type ExportPerson array{name: string, office: string, phone: string, email: string, segments: list<ExportSegment>}
 * @phpstan-type ExportSection array{city: string, people: list<ExportPerson>}
 */
class BestatterAbsenceExportService
{
    /**
     * Group visible pastors by city and build only releasable absence and contact details.
     *
     * @param  Collection<int, City>  $cities  Selected cities with their pastors loaded.
     * @param  Collection<int, Absence>  $absences  Approved absences with replacement relations loaded.
     * @param  list<int>  $visibleUserIds  User identifiers the requesting account may view.
     * @return list<ExportSection> Export sections.
     */
    public function build(
        Collection $cities,
        Collection $absences,
        array $visibleUserIds,
        Carbon $rangeStart,
        Carbon $rangeEnd,
    ): array {
        $absencesByUser = $absences->groupBy('user_id');
        $assignedUserIds = [];
        $sections = [];

        foreach ($cities->sortBy('name') as $city) {
            $people = [];
            foreach ($city->pastors->sortBy('last_name') as $pastor) {
                /** @var int $userId */
                $userId = $pastor->id;
                if (! in_array($userId, $visibleUserIds, true) || isset($assignedUserIds[$userId])) {
                    continue;
                }
                $assignedUserIds[$userId] = true;

                $segments = [];
                foreach ($absencesByUser->get($userId, new Collection) as $absence) {
                    foreach ($this->absenceSegments($absence, $rangeStart, $rangeEnd) as $segment) {
                        $key = $segment['sortKey'].'|'.serialize($segment['contacts']);
                        $segments[$key] = $segment;
                    }
                }
                usort($segments, static fn (array $left, array $right): int => $left['sortKey'] <=> $right['sortKey']);

                $people[] = [
                    'name' => $pastor->formatName(NameService::TITLE_FIRST_LAST),
                    'office' => (string) ($pastor->office ?? ''),
                    'phone' => (string) ($pastor->phone ?? ''),
                    'email' => (string) ($pastor->email ?? ''),
                    'segments' => array_values(array_map(
                        static fn (array $segment): array => [
                            'period' => $segment['period'],
                            'contacts' => $segment['contacts'],
                        ],
                        $segments,
                    )),
                ];
            }

            $sections[] = ['city' => $city->name, 'people' => $people];
        }

        return $sections;
    }

    /**
     * Break an absence into consecutive days that share the same replacement contacts.
     *
     * @param  Absence  $absence  Approved absence with replacements loaded.
     * @return list<array{sortKey: string, period: string, contacts: list<array{name: string, office: string, phone: string, email: string}>}> Segments clipped to the export range.
     */
    private function absenceSegments(Absence $absence, Carbon $rangeStart, Carbon $rangeEnd): array
    {
        $start = $absence->from->copy()->startOfDay()->max($rangeStart->copy()->startOfDay());
        $end = $absence->to->copy()->startOfDay()->min($rangeEnd->copy()->startOfDay());
        if ($start->greaterThan($end)) {
            return [];
        }

        /** @var list<array{from: Carbon, to: Carbon, period: string, poolmaster: mixed, user: User|null}> $entries */
        $entries = array_values($absence->fullReplacementArray);
        $segments = [];
        $segmentStart = $start->copy();
        $previousContacts = $this->contactsForDate($entries, $start);
        $previousSignature = serialize($previousContacts);

        for ($day = $start->copy()->addDay(); $day->lessThanOrEqualTo($end); $day->addDay()) {
            $contacts = $this->contactsForDate($entries, $day);
            $signature = serialize($contacts);
            if ($signature !== $previousSignature) {
                $segments[] = $this->formatSegment($segmentStart, $day->copy()->subDay(), $previousContacts);
                $segmentStart = $day->copy();
                $previousContacts = $contacts;
                $previousSignature = $signature;
            }
        }

        $segments[] = $this->formatSegment($segmentStart, $end, $previousContacts);

        return $segments;
    }

    /**
     * Select and deduplicate the contacts responsible on one calendar day.
     *
     * @param  list<array{from: Carbon, to: Carbon, period: string, poolmaster: mixed, user: User|null}>  $entries  Replacement periods.
     * @return list<array{name: string, office: string, phone: string, email: string}> Contacts for that day.
     */
    private function contactsForDate(array $entries, Carbon $day): array
    {
        $contacts = [];
        foreach ($entries as $entry) {
            if ($day->lessThan($entry['from']->copy()->startOfDay())
                || $day->greaterThan($entry['to']->copy()->startOfDay())) {
                continue;
            }
            $user = $entry['user'];
            if (! $user instanceof User) {
                continue;
            }

            $contact = [
                'name' => $user->formatName(NameService::TITLE_FIRST_LAST),
                'office' => (string) ($user->office ?? ''),
                'phone' => (string) ($user->phone ?? ''),
                'email' => (string) ($user->email ?? ''),
            ];
            $contacts[serialize($contact)] = $contact;
        }

        ksort($contacts);

        return array_values($contacts);
    }

    /**
     * Format a consecutive period and its optional contact list for the PDF.
     *
     * @param  Carbon  $start  Segment start.
     * @param  Carbon  $end  Segment end.
     * @param  list<array{name: string, office: string, phone: string, email: string}>  $contacts  Responsible contacts.
     * @return array{sortKey: string, period: string, contacts: list<array{name: string, office: string, phone: string, email: string}>} Formatted export segment.
     */
    private function formatSegment(Carbon $start, Carbon $end, array $contacts): array
    {
        return [
            'sortKey' => $start->format('Y-m-d'),
            'period' => StringTool::durationText($start, $end),
            'contacts' => $contacts,
        ];
    }
}
