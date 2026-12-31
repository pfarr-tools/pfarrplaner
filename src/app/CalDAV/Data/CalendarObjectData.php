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

namespace App\CalDAV\Data;

/**
 * Ein einzelnes, serialisiertes Kalenderobjekt für CalDAV.
 */
final readonly class CalendarObjectData
{
    /**
     * Erzeugt ein Kalenderobjekt mit deterministischem ETag.
     */
    public function __construct(
        public string $uri,
        public string $calendarData,
        public string $etag,
        public int $lastModified,
    ) {}

    /**
     * Liefert die Länge des iCalendar-Inhalts in Bytes.
     */
    public function size(): int
    {
        return strlen($this->calendarData);
    }

    /**
     * Liefert den Content-Type für iCalendar-Daten.
     */
    public function contentType(): string
    {
        return 'text/calendar; charset=utf-8';
    }

    /**
     * Liefert den Last-Modified-Header in RFC-2822-Form.
     */
    public function lastModifiedHeader(): string
    {
        return gmdate('D, d M Y H:i:s', $this->lastModified).' GMT';
    }
}
