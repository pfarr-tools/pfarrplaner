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

namespace App\Calendar\Contracts;

use App\Calendar\Data\CalendarEntryData;

/**
 * Übersetzt eine fachliche Quelle in Kalendereinträge des Read Models.
 */
interface CalendarProjector
{
    /**
     * Liefert den stabilen Quellalias, für den dieser Projector zuständig ist.
     */
    public function sourceType(): string;

    /**
     * Liefert alle gewünschten Einträge der Quelle.
     *
     * @return list<CalendarEntryData>
     */
    public function projectAll(): array;

    /**
     * Liefert alle gewünschten Einträge eines einzelnen Quelldatensatzes.
     *
     * @return list<CalendarEntryData>
     */
    public function projectSource(string $sourceId): array;
}
