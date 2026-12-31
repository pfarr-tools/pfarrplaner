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

namespace App\Calendar\Sync;

use App\Models\Calendar\CalendarEntry;

/**
 * Ergebnis einer inkrementellen Kalendersynchronisation.
 */
final readonly class CalendarSyncResult
{
    /**
     * @param  list<CalendarEntry>  $entries  Hinzugefügte oder geänderte, aktuell sichtbare Einträge.
     * @param  list<string>  $removedUuids  Entfernte oder aus dem Filter gefallene Eintrags-UUIDs.
     * @param  string  $syncToken  Neuer oder aktueller Sync-Token.
     * @param  bool  $fullResyncRequired  Ob der Client vollständig neu synchronisieren muss.
     * @param  int  $sequence  Konsistente Sequenz des Ergebnisses.
     */
    public function __construct(
        public array $entries,
        public array $removedUuids,
        public string $syncToken,
        public bool $fullResyncRequired,
        public int $sequence,
    ) {}
}
