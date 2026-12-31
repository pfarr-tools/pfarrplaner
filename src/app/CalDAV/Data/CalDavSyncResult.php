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
 * Ergebnis einer inkrementellen CalDAV-Synchronisation.
 */
final readonly class CalDavSyncResult
{
    /**
     * @param  list<CalendarObjectData>  $changedObjects  Hinzugefügte oder geänderte Objekte.
     * @param  list<string>  $deletedUris  Entfernte Objekt-URIs.
     */
    public function __construct(
        public array $changedObjects,
        public array $deletedUris,
        public string $syncToken,
        public bool $fullSync = false,
    ) {}
}
