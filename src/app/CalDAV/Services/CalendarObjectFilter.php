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

namespace App\CalDAV\Services;

use App\CalDAV\Data\CalendarObjectData;
use App\CalDAV\Data\DavCalendarFilter;
use DateTimeImmutable;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Reader;

/**
 * Filtert serialisierte Kalenderobjekte nach Komponententyp und Zeitraum.
 */
class CalendarObjectFilter
{
    /**
     * Prüft, ob ein Kalenderobjekt einem Calendar-Query-Filter entspricht.
     */
    public function matches(CalendarObjectData $object, ?DavCalendarFilter $filter): bool
    {
        if ($filter === null) {
            return str_contains($object->calendarData, 'BEGIN:VEVENT');
        }
        if ($filter->component !== null && $filter->component !== 'VEVENT') {
            return false;
        }
        if (! str_contains($object->calendarData, 'BEGIN:VEVENT')) {
            return false;
        }
        if ($filter->start === null && $filter->end === null) {
            return true;
        }
        try {
            $calendar = Reader::read($object->calendarData);
        } catch (\Throwable) {
            return true;
        }
        if (! $calendar instanceof VCalendar) {
            return true;
        }
        $rangeStart = $filter->start !== null
            ? $filter->start->toDateTimeImmutable()
            : new DateTimeImmutable('1900-01-01 00:00:00', new \DateTimeZone('UTC'));
        $rangeEnd = $filter->end !== null
            ? $filter->end->toDateTimeImmutable()
            : new DateTimeImmutable('9999-12-31 23:59:59', new \DateTimeZone('UTC'));
        foreach ($calendar->getComponents() as $component) {
            if (! $component instanceof VEvent) {
                continue;
            }
            try {
                if ($component->isInTimeRange($rangeStart, $rangeEnd)) {
                    return true;
                }
            } catch (\Throwable) {
                return true;
            }
        }

        return false;
    }
}
