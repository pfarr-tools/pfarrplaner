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
    ): void {
        /** @var VEvent $event */
        $event = $calendar->add('VEVENT');
        $createdAt ??= $data->startsAt;
        $updatedAt ??= $createdAt;

        $stableId = $uid ?? $data->sourceType.'-'.$data->sourceId.($data->sourceKey !== '' ? '-'.$data->sourceKey : '');
        $this->setProperty($event, 'UID', $stableId.'@pfarrplaner');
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
     * Setzt eine Eigenschaft und entfernt eine vorhandene Instanz.
     */
    private function setProperty(VEvent $event, string $name, string|int $value): void
    {
        $event->remove($name);
        $event->add($name, $value);
    }
}
