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
     * @param  list<int|string>|null  $locationIds  Erlaubte Veranstaltungsorte.
     * @param  list<int|string>|null  $sourceIds  Erlaubte fachliche Quellkennungen.
     * @param  bool  $includeRecurring  Ob Serien-Master auch vor dem Zeitraum geladen werden.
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
        public ?array $locationIds = null,
        public ?array $sourceIds = null,
        public bool $includeRecurring = false,
    ) {
        if ($end <= $start) {
            throw new InvalidArgumentException('Das Abfrageende muss nach dem Beginn liegen.');
        }
    }

    /**
     * Kopiert die Abfrage mit erweiterten Gemeinde-IDs.
     *
     * @param  list<int|string>  $cityIds  Erweiterte Gemeinde-IDs.
     */
    public function withCityIds(array $cityIds): self
    {
        return new self(
            start: $this->start,
            end: $this->end,
            types: $this->types,
            sourceTypes: $this->sourceTypes,
            cityIds: $cityIds,
            organizationIds: $this->organizationIds,
            userIds: $this->userIds,
            roles: $this->roles,
            tagIds: $this->tagIds,
            statuses: $this->statuses,
            visibilities: $this->visibilities,
            busy: $this->busy,
            uid: $this->uid,
            locationIds: $this->locationIds,
            sourceIds: $this->sourceIds,
            includeRecurring: $this->includeRecurring,
        );
    }

    /**
     * Kopiert die Abfrage mit erweiterten Orts-IDs.
     *
     * @param  list<int|string>  $locationIds  Erweiterte Orts-IDs.
     */
    public function withLocationIds(array $locationIds): self
    {
        return new self(
            start: $this->start,
            end: $this->end,
            types: $this->types,
            sourceTypes: $this->sourceTypes,
            cityIds: $this->cityIds,
            organizationIds: $this->organizationIds,
            userIds: $this->userIds,
            roles: $this->roles,
            tagIds: $this->tagIds,
            statuses: $this->statuses,
            visibilities: $this->visibilities,
            busy: $this->busy,
            uid: $this->uid,
            locationIds: $locationIds,
            sourceIds: $this->sourceIds,
            includeRecurring: $this->includeRecurring,
        );
    }

    /**
     * Kopiert die Abfrage mit eingeschlossenen Serien-Mastern.
     *
     * @param  bool  $includeRecurring  Ob Serien-Master auch vor dem Zeitraum geladen werden.
     */
    public function withIncludeRecurring(bool $includeRecurring = true): self
    {
        return new self(
            start: $this->start,
            end: $this->end,
            types: $this->types,
            sourceTypes: $this->sourceTypes,
            cityIds: $this->cityIds,
            organizationIds: $this->organizationIds,
            userIds: $this->userIds,
            roles: $this->roles,
            tagIds: $this->tagIds,
            statuses: $this->statuses,
            visibilities: $this->visibilities,
            busy: $this->busy,
            uid: $this->uid,
            locationIds: $this->locationIds,
            sourceIds: $this->sourceIds,
            includeRecurring: $includeRecurring,
        );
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
