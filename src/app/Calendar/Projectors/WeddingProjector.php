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
use App\Models\Rites\Wedding;
use Carbon\CarbonInterface;

/**
 * Projiziert Traugespräche und Jahrestage der Trauung (ohne den Haupttermin).
 */
class WeddingProjector implements CalendarProjector
{
    use ReadsModelText;

    /**
     * Liefert den stabilen Quellalias des Projectors.
     */
    public function sourceType(): string
    {
        return 'wedding';
    }

    /**
     * @return list<CalendarEntryData>
     */
    public function projectAll(): array
    {
        $entries = [];
        /** @var Wedding $wedding */
        foreach (Wedding::query()->with('service.participants')->get() as $wedding) {
            array_push($entries, ...$this->projectModel($wedding));
        }

        return $entries;
    }

    /**
     * @return list<CalendarEntryData>
     */
    public function projectSource(string $sourceId): array
    {
        $wedding = Wedding::query()->with('service.participants')->find($sourceId);

        return $wedding instanceof Wedding ? $this->projectModel($wedding) : [];
    }

    /**
     * @return list<CalendarEntryData>
     */
    private function projectModel(Wedding $wedding): array
    {
        $entries = [];
        $service = $wedding->service;
        $spouse1 = $this->text($wedding->spouse1_name);
        $spouse2 = $this->text($wedding->spouse2_name);
        $serviceDate = $service?->trueDate();
        $description = $this->description($wedding);
        $cityIds = $service?->city_id !== null ? [$service->city_id] : [];
        $locationIds = $service?->location_id !== null ? [$service->location_id] : [];
        $participants = [];
        if ($service !== null) {
            foreach ($service->participants as $participant) {
                $role = $participant->pivot->getAttribute('category');
                $participants[] = ['id' => $participant->id, 'role' => is_scalar($role) ? (string) $role : 'participant'];
            }
        }

        if ($wedding->appointment instanceof CarbonInterface) {
            $start = $wedding->appointment->copy()->setTimezone('Europe/Berlin');
            $entries[] = CalendarEntryData::fromArray([
                'source_type' => $this->sourceType(),
                'source_id' => (string) $wedding->id,
                'source_key' => 'prep',
                'type' => 'wedding_prep',
                'title' => 'Traugespräch '.$spouse1.' / '.$spouse2,
                'description' => $description,
                'location' => $this->text($wedding->getAttributes()['appointment_address'] ?? ''),
                'starts_at' => $start,
                'ends_at' => $start->copy()->addHour(),
                'timezone' => 'Europe/Berlin',
                'status' => CalendarEntryStatus::CONFIRMED,
                'busy' => true,
                'visibility' => CalendarEntryVisibility::CONFIDENTIAL,
                'categories' => ['Traugespräch', 'Amtskalender: Amtshandlungen'],
                'participants' => $participants,
                'metadata' => ['rite_id' => $wedding->id, 'service_id' => $wedding->service_id],
                'city_ids' => $cityIds,
                'location_ids' => $locationIds,
            ]);
        }

        if ($serviceDate instanceof CarbonInterface) {
            $start = $serviceDate->copy()->setTimezone('Europe/Berlin')->startOfDay()->addYear();
            $entries[] = CalendarEntryData::fromArray([
                'source_type' => $this->sourceType(),
                'source_id' => (string) $wedding->id,
                'source_key' => 'anniv',
                'type' => 'wedding_anniversary',
                'title' => '1. Jahrestag der Trauung von '.$spouse1.' / '.$spouse2,
                'description' => $description,
                'location' => '',
                'starts_at' => $start,
                'ends_at' => $start->copy()->addDay(),
                'all_day' => true,
                'timezone' => 'Europe/Berlin',
                'status' => CalendarEntryStatus::CONFIRMED,
                'busy' => false,
                'visibility' => CalendarEntryVisibility::CONFIDENTIAL,
                'categories' => ['Jahrestag Trauung'],
                'participants' => $participants,
                'metadata' => ['rite_id' => $wedding->id, 'service_id' => $wedding->service_id],
                'city_ids' => $cityIds,
                'location_ids' => $locationIds,
            ]);
        }

        return $entries;
    }

    /**
     * Baut die Kontaktbeschreibung für Trautermine.
     */
    private function description(Wedding $wedding): string
    {
        $contact = trim(
            $this->text($wedding->spouse1_name).' '.$this->text($wedding->spouse1_phone).' '
            .$this->text($wedding->spouse1_email).' / '.$this->text($wedding->spouse2_name).' '
            .$this->text($wedding->spouse2_phone).' '.$this->text($wedding->spouse2_email)
        );

        return 'Trauung im Pfarrplaner. Kontakt: '.$contact;
    }
}
