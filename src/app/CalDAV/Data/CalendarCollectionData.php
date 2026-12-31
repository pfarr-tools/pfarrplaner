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
 * Typisierte Metadaten eines CalDAV-Kalenders.
 */
final readonly class CalendarCollectionData
{
    /**
     * Erzeugt die Kalender-Metadaten.
     */
    public function __construct(
        public int $connectionId,
        public string $slug,
        public string $title,
        public ?string $description = null,
        public ?string $color = null,
    ) {}
}
