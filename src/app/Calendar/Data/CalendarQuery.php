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

use App\Calendar\Enums\CalendarEntryStatus;
use App\Calendar\Enums\CalendarEntryVisibility;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Typisierte Filterdefinition für Kalenderabfragen.
 *
 * Filter schränken die Ergebnismenge ein, ersetzen aber niemals die
 * Autorisierung durch den CalendarQueryService.
 */
final readonly class CalendarQuery
{
    /**
     * @param  list<string>|null  $types  Erlaubte Eintragstypen.
     * @param  list<string>|null  $sourceTypes  Erlaubte Quellaliasse.
     * @param  list<int|string>|null  $cityIds  Erlaubte Gemeinden.
     * @param  list<int|string>|null  $organizationIds  Erlaubte stabile Organisationsidentitäten (über Legacy-Gemeinden).
     * @param  list<int|string>|null  $userIds  Erlaubte beteiligte Personen.
     * @param  list<string>|null  $roles  Erlaubte Beteiligungsrollen.
     * @param  list<int|string>|null  $tagIds  Erlaubte Tags.
     * @param  list<CalendarEntryStatus>|null  $statuses  Erlaubte Statuswerte.
     * @param  list<CalendarEntryVisibility>|null  $visibilities  Zusätzliche Sichtbarkeitsauswahl (innerhalb der Autorisierung).
     */
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public ?array $types = null,
        public ?array $sourceTypes = null,
        public ?array $cityIds = null,
        public ?array $organizationIds = null,
        public ?array $userIds = null,
        public ?array $roles = null,
        public ?array $tagIds = null,
        public ?array $statuses = null,
        public ?array $visibilities = null,
        public ?bool $busy = null,
        public ?string $uid = null,
    ) {
        if ($end <= $start) {
            throw new InvalidArgumentException('Das Abfrageende muss nach dem Beginn liegen.');
        }
    }

    /**
     * Erstellt eine offene Zeitraumabfrage.
     */
    public static function forRange(CarbonInterface $start, CarbonInterface $end): self
    {
        return new self(
            start: CarbonImmutable::instance($start)->utc(),
            end: CarbonImmutable::instance($end)->utc(),
        );
    }
}
