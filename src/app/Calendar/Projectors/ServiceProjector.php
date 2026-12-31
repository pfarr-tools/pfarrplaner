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
use App\Models\Service;

/**
 * Projiziert Gottesdienste als Haupttermine in das Calendar Read Model.
 *
 * Zusatztermine und Jahrestage von Kasualien gehören zu den jeweiligen
 * Riten-Projectors, damit derselbe Haupttermin nicht doppelt entsteht.
 */
class ServiceProjector implements CalendarProjector
{
    use ReadsModelText;

    /**
     * Liefert den stabilen Quellalias des Projectors.
     */
    public function sourceType(): string
    {
        return 'service';
    }

    /**
     * @return list<CalendarEntryData>
     */
    public function projectAll(): array
    {
        $entries = [];
        /** @var Service $service */
        foreach (Service::query()->isNotAgenda()->with([
            'location',
            'city',
            'participants',
            'relatedCities',
            'tags',
        ])->get() as $service) {
            $entry = $this->projectModel($service);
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
        $service = Service::query()->isNotAgenda()->with([
            'location',
            'city',
            'participants',
            'relatedCities',
            'tags',
        ])->find($sourceId);
        if (! $service instanceof Service) {
            return [];
        }
        $entry = $this->projectModel($service);

        return $entry === null ? [] : [$entry];
    }

    /**
     * Übersetzt einen Gottesdienst in einen Kalendereintrag.
     */
    private function projectModel(Service $service): ?CalendarEntryData
    {
        $date = $service->date;
        if ($date === null) {
            return null;
        }
        $allDay = (bool) $service->is_allday;
        $start = $date->copy()->setTimezone('Europe/Berlin');
        if ($allDay) {
            $start = $start->startOfDay();
            $end = $start->copy()->addDay();
        } else {
            $end = $start->copy()->addHour();
        }

        $participants = [];
        foreach ($service->participants as $participant) {
            $role = $participant->pivot->getAttribute('category');
            $participants[] = ['id' => $participant->id, 'role' => is_scalar($role) ? (string) $role : 'participant'];
        }
        $cityIds = $service->city !== null ? [$service->city->id] : [];
        foreach ($service->relatedCities as $city) {
            $cityIds[] = $city->id;
        }
        $locationIds = $service->location_id !== null ? [$service->location_id] : [];

        return CalendarEntryData::fromArray([
            'source_type' => $this->sourceType(),
            'source_id' => (string) $service->id,
            'source_key' => '',
            'type' => 'service',
            'title' => $service->titleTextWithParticipants(),
            'description' => '',
            'location' => $this->text($service->getLocationTextAttribute()),
            'starts_at' => $start,
            'ends_at' => $end,
            'all_day' => $allDay,
            'timezone' => 'Europe/Berlin',
            'status' => CalendarEntryStatus::CONFIRMED,
            'busy' => true,
            'visibility' => (bool) $service->hidden ? CalendarEntryVisibility::INTERNAL : CalendarEntryVisibility::PUBLIC,
            'categories' => ['Gottesdienst'],
            'metadata' => [
                'hidden' => (bool) $service->hidden,
                'event_class' => $service->event_class,
            ],
            'participants' => $participants,
            'city_ids' => array_values(array_unique($cityIds)),
            'location_ids' => array_values(array_unique($locationIds)),
            'tag_ids' => $service->tags->pluck('id')->all(),
        ]);
    }
}
