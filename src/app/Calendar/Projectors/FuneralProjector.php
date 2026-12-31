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
use App\Models\Rites\Funeral;
use Carbon\CarbonInterface;

/**
 * Projiziert Trauergespräche und Jahrestage der Bestattung (ohne den Haupttermin).
 */
class FuneralProjector implements CalendarProjector
{
    use ReadsModelText;

    /**
     * Liefert den stabilen Quellalias des Projectors.
     */
    public function sourceType(): string
    {
        return 'funeral';
    }

    /**
     * @return list<CalendarEntryData>
     */
    public function projectAll(): array
    {
        $entries = [];
        /** @var Funeral $funeral */
        foreach (Funeral::query()->with('service.participants')->get() as $funeral) {
            array_push($entries, ...$this->projectModel($funeral));
        }

        return $entries;
    }

    /**
     * @return list<CalendarEntryData>
     */
    public function projectSource(string $sourceId): array
    {
        $funeral = Funeral::query()->with('service.participants')->find($sourceId);

        return $funeral instanceof Funeral ? $this->projectModel($funeral) : [];
    }

    /**
     * @return list<CalendarEntryData>
     */
    private function projectModel(Funeral $funeral): array
    {
        $entries = [];
        $service = $funeral->service;
        $buriedName = $this->text($funeral->buried_name);
        $serviceDate = $service?->date;
        $description = $this->description($funeral);
        $cityIds = $service?->city_id !== null ? [$service->city_id] : [];
        $locationIds = $service?->location_id !== null ? [$service->location_id] : [];
        $participants = [];
        if ($service !== null) {
            foreach ($service->participants as $participant) {
                $role = $participant->pivot->getAttribute('category');
                $participants[] = ['id' => $participant->id, 'role' => is_scalar($role) ? (string) $role : 'participant'];
            }
        }

        if ($funeral->appointment instanceof CarbonInterface) {
            $start = $funeral->appointment->copy()->setTimezone('Europe/Berlin');
            $entries[] = CalendarEntryData::fromArray([
                'source_type' => $this->sourceType(),
                'source_id' => (string) $funeral->id,
                'source_key' => 'prep',
                'type' => 'funeral_prep',
                'title' => 'Trauergespräch '.$buriedName,
                'description' => $description,
                'location' => $this->text($funeral->appointment_address),
                'starts_at' => $start,
                'ends_at' => $start->copy()->addHour(),
                'timezone' => 'Europe/Berlin',
                'status' => CalendarEntryStatus::CONFIRMED,
                'busy' => true,
                'visibility' => CalendarEntryVisibility::CONFIDENTIAL,
                'categories' => ['Trauergespräch', 'Amtskalender: Seelsorge/Diakonie'],
                'participants' => $participants,
                'metadata' => ['rite_id' => $funeral->id, 'service_id' => $funeral->service_id],
                'city_ids' => $cityIds,
                'location_ids' => $locationIds,
            ]);
        }

        if ($serviceDate instanceof CarbonInterface) {
            $start = $serviceDate->copy()->setTimezone('Europe/Berlin')->startOfDay()->addYear();
            $entries[] = CalendarEntryData::fromArray([
                'source_type' => $this->sourceType(),
                'source_id' => (string) $funeral->id,
                'source_key' => 'anniv',
                'type' => 'funeral_anniversary',
                'title' => '1. Jahrestag der Beerdigung von '.$buriedName,
                'description' => $description,
                'location' => $this->text($funeral->relative_address),
                'starts_at' => $start,
                'ends_at' => $start->copy()->addDay(),
                'all_day' => true,
                'timezone' => 'Europe/Berlin',
                'status' => CalendarEntryStatus::CONFIRMED,
                'busy' => false,
                'visibility' => CalendarEntryVisibility::CONFIDENTIAL,
                'categories' => ['Jahrestag Beerdigung'],
                'participants' => $participants,
                'metadata' => ['rite_id' => $funeral->id, 'service_id' => $funeral->service_id],
                'city_ids' => $cityIds,
                'location_ids' => $locationIds,
            ]);
        }

        return $entries;
    }

    /**
     * Baut die Beschreibung für Bestattungstermine.
     */
    private function description(Funeral $funeral): string
    {
        return trim($this->text($funeral->type).' Kontakt: '.$this->text($funeral->relative_contact_data));
    }
}
