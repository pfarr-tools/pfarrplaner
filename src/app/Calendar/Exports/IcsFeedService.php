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

namespace App\Calendar\Exports;

use App\Calendar\Data\CalendarFeedData;
use App\Calendar\Serialization\ICalendarSerializer;
use App\Models\Calendar\CalendarEntry;

/**
 * Erzeugt eine read-only ICS-Ausgabe aus bereits autorisierten Kalendereinträgen.
 */
class IcsFeedService
{
    /**
     * Injiziert den zentralen iCalendar-Serializer.
     */
    public function __construct(private readonly ICalendarSerializer $serializer) {}

    /**
     * @param  iterable<CalendarEntry>  $entries  Autorisierte Einträge.
     */
    public function render(iterable $entries): CalendarFeedData
    {
        $content = $this->serializer->serializeModels($entries);

        return new CalendarFeedData($content, $this->serializer->etag($content));
    }
}
