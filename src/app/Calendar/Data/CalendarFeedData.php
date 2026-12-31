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

namespace App\Calendar\Data;

/**
 * Gerenderte Kalenderausgabe mit deterministischem ETag.
 */
final readonly class CalendarFeedData
{
    /**
     * Erstellt die gerenderte Ausgabe mit Inhalt, ETag und Content-Type.
     */
    public function __construct(
        public string $content,
        public string $etag,
        public string $contentType = 'text/calendar; charset=utf-8',
    ) {}
}
