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

namespace App\Calendar\Serialization;

use App\Calendar\Data\CalendarEntryData;
use App\Calendar\Enums\CalendarEntryStatus;
use App\Models\Calendar\CalendarEntry;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;

/**
 * Deterministischer iCalendar-Serializer auf Basis von sabre/vobject.
 */
class ICalendarSerializer
{
    /**
     * Serialisiert ein Modell.
     */
    public function serializeModel(CalendarEntry $entry): string
    {
        return $this->serializeEntry(
            $entry->toCalendarEntryData(),
            $entry->created_at,
            $entry->updated_at,
            $entry->revision,
            $entry->uuid,
        );
    }

    /**
     * Serialisiert mehrere Modelle als Kalender.
     *
     * @param  iterable<CalendarEntry>  $entries  Zu serialisierende Einträge.
     */
    public function serializeModels(iterable $entries): string
    {
        $calendar = $this->newCalendar();
        foreach ($entries as $entry) {
            $this->addEvent($calendar, $entry->toCalendarEntryData(), $entry->created_at, $entry->updated_at, $entry->revision, $entry->uuid);
        }

        return $calendar->serialize();
    }

    /**
     * Serialisiert mehrere Modelle mit vollständig vorgegebenen Legacy-UIDs.
     *
     * @param  iterable<CalendarEntry>  $entries  Zu serialisierende Einträge.
     * @param  callable(CalendarEntry): string  $uidResolver  Liefert die vollständige UID.
     */
    public function serializeModelsWithUids(iterable $entries, callable $uidResolver): string
    {
        $calendar = $this->newCalendar();
        foreach ($entries as $entry) {
            $uid = $uidResolver($entry);
            if ($uid === '') {
                $uid = $entry->uuid;
            }
            $this->addEvent($calendar, $entry->toCalendarEntryData(), $entry->created_at, $entry->updated_at, $entry->revision, $uid, false);
        }

        return $calendar->serialize();
    }

    /**
     * Serialisiert eine DTO als VEVENT in einen frischen Kalender.
     */
    public function serializeEntry(
        CalendarEntryData $data,
        ?CarbonInterface $createdAt = null,
        ?CarbonInterface $updatedAt = null,
        int $revision = 1,
        ?string $uid = null,
    ): string {
        $calendar = $this->newCalendar();
        $this->addEvent($calendar, $data, $createdAt, $updatedAt, $revision, $uid);

        return $calendar->serialize();
    }

    /**
     * Serialisiert eine DTO mit einer vollständig vorgegebenen Legacy-UID.
     */
    public function serializeEntryWithUid(
        CalendarEntryData $data,
        string $uid,
        ?CarbonInterface $createdAt = null,
        ?CarbonInterface $updatedAt = null,
        int $revision = 1,
    ): string {
        $calendar = $this->newCalendar();
        $this->addEvent($calendar, $data, $createdAt, $updatedAt, $revision, $uid, false);

        return $calendar->serialize();
    }

    /**
     * Erzeugt einen deterministischen ETag aus dem serialisierten Inhalt.
     */
    public function etag(string $serialized): string
    {
        return '"'.sha1($serialized).'"';
    }

    /**
     * Erstellt einen leeren VCALENDAR-Container mit Pfarrplaner-Metadaten.
     */
    private function newCalendar(): VCalendar
    {
        $calendar = new VCalendar([
            'PRODID' => '-//Pfarrplaner//Kalender 3.0//DE',
            'VERSION' => '2.0',
            'CALSCALE' => 'GREGORIAN',
            'METHOD' => 'PUBLISH',
        ]);
        $calendar->add('X-WR-TIMEZONE', 'Europe/Berlin');

        return $calendar;
    }

    /**
     * Fügt ein VEVENT mit stabiler Identität und iCalendar-Eigenschaften hinzu.
     */
    private function addEvent(
        VCalendar $calendar,
        CalendarEntryData $data,
        ?CarbonInterface $createdAt,
        ?CarbonInterface $updatedAt,
        int $revision,
        ?string $uid,
        bool $appendDomain = true,
    ): void {
        /** @var VEvent $event */
        $event = $calendar->add('VEVENT');
        $createdAt ??= $data->startsAt;
        $updatedAt ??= $createdAt;

        if (! $appendDomain && is_string($uid) && $uid !== '') {
            $stableUid = $uid;
        } else {
            $stableId = $data->seriesUuid
                ?? $uid
                ?? $data->sourceType.'-'.$data->sourceId.($data->sourceKey !== '' ? '-'.$data->sourceKey : '');
            $stableUid = $stableId.'@pfarrplaner';
        }
        $this->setProperty($event, 'UID', $stableUid);
        $this->setProperty($event, 'DTSTAMP', $updatedAt->copy()->utc()->format('Ymd\THis\Z'));
        $this->setProperty($event, 'CREATED', $createdAt->copy()->utc()->format('Ymd\THis\Z'));
        $this->setProperty($event, 'LAST-MODIFIED', $updatedAt->copy()->utc()->format('Ymd\THis\Z'));
        $this->setProperty($event, 'SEQUENCE', max(0, $revision));
        $this->setProperty($event, 'SUMMARY', $data->title);
        $this->setProperty($event, 'DESCRIPTION', $data->description);
        $this->setProperty($event, 'LOCATION', $data->location);
        $this->setProperty($event, 'TRANSP', $data->busy ? 'OPAQUE' : 'TRANSPARENT');
        $this->setProperty($event, 'STATUS', match ($data->status) {
            CalendarEntryStatus::CONFIRMED => 'CONFIRMED',
            CalendarEntryStatus::TENTATIVE => 'TENTATIVE',
            CalendarEntryStatus::CANCELLED => 'CANCELLED',
        });
        if ($data->categories !== []) {
            $this->setProperty($event, 'CATEGORIES', implode(',', $data->categories));
        }
        if ($data->isException && $data->recurrenceId !== null && $data->recurrenceId !== '') {
            $this->addRecurrenceId($calendar, $event, $data);
        }
        if (! $data->isException) {
            $this->addRecurrenceRules($calendar, $event, $data);
        }

        if ($data->allDay) {
            $start = $data->startsAt->copy()->setTimezone($data->timezone)->format('Ymd');
            $end = $data->endsAt->copy()->setTimezone($data->timezone)->format('Ymd');
            $dtStart = $calendar->createProperty('DTSTART', $start);
            $dtStart['VALUE'] = 'DATE';
            $event->add($dtStart);
            $dtEnd = $calendar->createProperty('DTEND', $end);
            $dtEnd['VALUE'] = 'DATE';
            $event->add($dtEnd);
        } else {
            $this->setProperty($event, 'DTSTART', $data->startsAt->copy()->utc()->format('Ymd\THis\Z'));
            $this->setProperty($event, 'DTEND', $data->endsAt->copy()->utc()->format('Ymd\THis\Z'));
        }
    }

    /**
     * Fügt RRULE sowie RDATE-/EXDATE-Listen aus den Metadaten hinzu.
     */
    private function addRecurrenceRules(VCalendar $calendar, VEvent $event, CalendarEntryData $data): void
    {
        $rule = $data->metadata['rrule'] ?? null;
        $hasRule = false;
        if (is_string($rule) && trim($rule) !== '') {
            $normalized = preg_replace('/^RRULE:/i', '', trim($rule));
            if (is_string($normalized) && $normalized !== '') {
                if ($data->allDay) {
                    $normalized = (string) preg_replace_callback(
                        '/UNTIL=(\d{8})(?:T\d{6}Z?)?/i',
                        static fn (array $match): string => 'UNTIL='.$match[1],
                        $normalized,
                    );
                }
                $this->setProperty($event, 'RRULE', $normalized);
                $hasRule = true;
            }
        }
        if (! $hasRule) {
            return;
        }
        foreach (['exdates' => 'EXDATE', 'rdates' => 'RDATE'] as $metadataKey => $propertyName) {
            $rawValues = $data->metadata[$metadataKey] ?? [];
            if (is_string($rawValues)) {
                $values = [$rawValues];
            } elseif (is_array($rawValues)) {
                $values = $rawValues;
            } else {
                continue;
            }
            foreach ($values as $value) {
                if (! is_string($value) || trim($value) === '') {
                    continue;
                }
                $formatted = $this->formatRecurrenceValue(trim($value), $data);
                if ($formatted === null) {
                    continue;
                }
                $property = $calendar->createProperty($propertyName, $formatted['value']);
                if ($formatted['dateOnly']) {
                    $property['VALUE'] = 'DATE';
                }
                $event->add($property);
            }
        }
    }

    /**
     * Fügt eine RECURRENCE-ID für Ausnahmen einer Serie hinzu.
     */
    private function addRecurrenceId(VCalendar $calendar, VEvent $event, CalendarEntryData $data): void
    {
        $recurrenceId = $data->recurrenceId;
        if ($recurrenceId === null || $recurrenceId === '') {
            return;
        }
        $formatted = $this->formatRecurrenceValue($recurrenceId, $data);
        if ($formatted === null) {
            return;
        }
        $property = $calendar->createProperty('RECURRENCE-ID', $formatted['value']);
        if ($formatted['dateOnly']) {
            $property['VALUE'] = 'DATE';
        }
        $event->remove('RECURRENCE-ID');
        $event->add($property);
    }

    /**
     * Normalisiert Datums-/Zeitangaben aus Serienmetadaten für RDATE/EXDATE.
     *
     * @return array{value: string, dateOnly: bool}|null
     */
    private function formatRecurrenceValue(string $value, CalendarEntryData $data): ?array
    {
        if ($data->allDay) {
            if (preg_match('/^(\d{8})(?:T\d{6}Z?)?$/', $value, $matches) === 1) {
                return ['value' => $matches[1], 'dateOnly' => true];
            }
            try {
                $date = CarbonImmutable::parse($value, $data->timezone);

                return ['value' => $date->format('Ymd'), 'dateOnly' => true];
            } catch (\Throwable) {
                return null;
            }
        }
        if (preg_match('/^\d{8}$/', $value) === 1) {
            return ['value' => $value, 'dateOnly' => true];
        }
        if (preg_match('/^\d{8}T\d{6}Z$/', $value) === 1) {
            return ['value' => $value, 'dateOnly' => false];
        }
        try {
            if (preg_match('/^\d{8}T\d{6}$/', $value) === 1) {
                $date = CarbonImmutable::createFromFormat('!Ymd\THis', $value, $data->timezone);
                if ($date instanceof CarbonImmutable) {
                    return ['value' => $date->utc()->format('Ymd\THis\Z'), 'dateOnly' => false];
                }
            }
            $date = CarbonImmutable::parse($value, $data->timezone)->utc();

            return ['value' => $date->format('Ymd\THis\Z'), 'dateOnly' => false];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Setzt eine Eigenschaft und entfernt eine vorhandene Instanz.
     */
    private function setProperty(VEvent $event, string $name, string|int $value): void
    {
        $event->remove($name);
        $event->add($name, $value);
    }
}
