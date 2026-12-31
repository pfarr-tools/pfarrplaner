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

use Carbon\CarbonImmutable;

/**
 * Geparster Calendar-Query-Filter.
 */
final readonly class DavCalendarFilter
{
    /**
     * Erzeugt einen Filter für Komponententyp und Zeitraum.
     */
    public function __construct(
        public ?string $component = null,
        public ?CarbonImmutable $start = null,
        public ?CarbonImmutable $end = null,
    ) {}
}
