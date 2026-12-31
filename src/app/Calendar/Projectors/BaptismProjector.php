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
use App\Models\Rites\Baptism;
use Carbon\CarbonInterface;

/**
 * Projiziert Taufgespräche und Tauftags-Jubiläen (ohne den Haupttermin).
 */
class BaptismProjector implements CalendarProjector
{
    use ReadsModelText;

    /**
     * Liefert den stabilen Quellalias des Projectors.
     */
    public function sourceType(): string
    {
        return 'baptism';
    }

    /**
     * @return list<CalendarEntryData>
     */
    public function projectAll(): array
    {
        $entries = [];
        /** @var Baptism $baptism */
        foreach (Baptism::query()->with('service.participants')->get() as $baptism) {
            array_push($entries, ...$this->projectModel($baptism));
        }

        return $entries;
    }

    /**
     * @return list<CalendarEntryData>
     */
    public function projectSource(string $sourceId): array
    {
        $baptism = Baptism::query()->with('service.participants')->find($sourceId);

        return $baptism instanceof Baptism ? $this->projectModel($baptism) : [];
    }

    /**
     * @return list<CalendarEntryData>
     */
    private function projectModel(Baptism $baptism): array
    {
        $entries = [];
        $service = $baptism->service;
        $candidateName = $this->text($baptism->candidate_name);
        $serviceDate = $service?->date;
        $description = $this->description($baptism);
        $cityIds = $service?->city_id !== null ? [$service->city_id] : [];
        $locationIds = $service?->location_id !== null ? [$service->location_id] : [];
        $participants = [];
        if ($service !== null) {
            foreach ($service->participants as $participant) {
                $role = $participant->pivot->getAttribute('category');
                $participants[] = ['id' => $participant->id, 'role' => is_scalar($role) ? (string) $role : 'participant'];
            }
        }

        if ($baptism->appointment instanceof CarbonInterface) {
            $start = $baptism->appointment->copy()->setTimezone('Europe/Berlin');
            $entries[] = CalendarEntryData::fromArray([
                'source_type' => $this->sourceType(),
                'source_id' => (string) $baptism->id,
                'source_key' => 'prep',
                'type' => 'baptism_prep',
                'title' => 'Taufgespräch '.$candidateName,
                'description' => $description,
                'location' => $this->text($baptism->getAttributes()['appointment_address'] ?? ''),
                'starts_at' => $start,
                'ends_at' => $start->copy()->addHour(),
                'timezone' => 'Europe/Berlin',
                'status' => CalendarEntryStatus::CONFIRMED,
                'busy' => true,
                'visibility' => CalendarEntryVisibility::CONFIDENTIAL,
                'categories' => ['Taufgespräch', 'Amtskalender: Amtshandlungen'],
                'participants' => $participants,
                'metadata' => ['rite_id' => $baptism->id, 'service_id' => $baptism->service_id],
                'city_ids' => $cityIds,
                'location_ids' => $locationIds,
            ]);
        }

        if ($serviceDate instanceof CarbonInterface) {
            $start = $serviceDate->copy()->setTimezone('Europe/Berlin')->startOfDay()->addYear();
            $entries[] = CalendarEntryData::fromArray([
                'source_type' => $this->sourceType(),
                'source_id' => (string) $baptism->id,
                'source_key' => 'anniv',
                'type' => 'baptism_anniversary',
                'title' => '1. Jahrestag der Taufe von '.$candidateName,
                'description' => $description,
                'location' => $this->text($baptism->candidate_address),
                'starts_at' => $start,
                'ends_at' => $start->copy()->addDay(),
                'all_day' => true,
                'timezone' => 'Europe/Berlin',
                'status' => CalendarEntryStatus::CONFIRMED,
                'busy' => false,
                'visibility' => CalendarEntryVisibility::CONFIDENTIAL,
                'categories' => ['Jahrestag Taufe'],
                'participants' => $participants,
                'metadata' => ['rite_id' => $baptism->id, 'service_id' => $baptism->service_id],
                'city_ids' => $cityIds,
                'location_ids' => $locationIds,
            ]);
        }

        return $entries;
    }

    /**
     * Baut die Kontaktbeschreibung für Tauftermine.
     */
    private function description(Baptism $baptism): string
    {
        $contact = trim(implode(' ', [
            $this->text($baptism->candidate_name),
            $this->text($baptism->candidate_phone),
            $this->text($baptism->candidate_email),
        ]));

        return 'Taufe im Pfarrplaner. Kontakt: '.$contact;
    }
}
