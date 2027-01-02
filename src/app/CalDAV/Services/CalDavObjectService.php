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

namespace App\CalDAV\Services;

use App\CalDAV\Data\CalendarObjectData;
use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Serialization\ICalendarSerializer;
use App\Models\Calendar\CalendarEntry;
use App\Models\Calendar\External\CalendarConnection;
use App\Models\People\User;
use App\Models\Places\City;
use App\Services\CalendarFeedService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Erzeugt CalDAV-Kalenderobjekte aus dem zentralen Calendar Read Model.
 *
 * Bestehende Kalender-URIs und UIDs werden über die alten Modellklassen-Aliase
 * stabil weitergeführt, während Inhalte und Filter über CalendarQueryService,
 * CalendarAccessService und den zentralen ICalendarSerializer laufen.
 */
class CalDavObjectService
{
    /**
     * Erzeugt den Dienst mit Feed-Abfrage und Serializer.
     */
    public function __construct(
        private readonly CalendarFeedService $feeds,
        private readonly ICalendarSerializer $serializer,
    ) {}

    /**
     * Liefert alle Kalenderobjekte einer Verbindung in deterministischer Reihenfolge.
     *
     * Optional wird die Erzeugung auf einen Zeitraum eingegrenzt, damit
     * calendar-query-Abfragen nicht den gesamten Kalender serialisieren.
     *
     * @param  CarbonImmutable|null  $rangeStart  Optionaler Beginn des Zeitraums.
     * @param  CarbonImmutable|null  $rangeEnd  Optionales Ende des Zeitraums.
     * @return list<CalendarObjectData>
     */
    public function objectsFor(
        User $user,
        CalendarConnection $connection,
        ?CarbonImmutable $rangeStart = null,
        ?CarbonImmutable $rangeEnd = null,
    ): array {
        $host = $this->host();
        $objects = [];
        foreach ($this->entriesFor($user, $connection, $rangeStart, $rangeEnd) as $entry) {
            $object = $this->serializeEntry($entry, $host);
            $objects[$object->uri] = $object;
        }
        ksort($objects);

        return array_values($objects);
    }

    /**
     * Liefert eine gebündelte Auswahl an Kalenderobjekten anhand ihrer URIs.
     *
     * @param  list<string>  $uris  Angeforderte Objekt-URIs.
     * @return list<CalendarObjectData>
     */
    public function objectsForUris(User $user, CalendarConnection $connection, array $uris): array
    {
        if ($uris === []) {
            return [];
        }
        $wanted = [];
        foreach ($uris as $uri) {
            $wanted[$uri] = true;
        }
        $host = $this->host();
        $objects = [];
        foreach ($this->entriesFor($user, $connection) as $entry) {
            $uri = $this->uriFor($entry);
            if (! isset($wanted[$uri])) {
                continue;
            }
            $objects[$uri] = $this->serializeEntry($entry, $host);
        }
        ksort($objects);

        return array_values($objects);
    }

    /**
     * Sucht ein einzelnes Kalenderobjekt anhand seiner URI.
     */
    public function objectForUri(User $user, CalendarConnection $connection, string $uri): ?CalendarObjectData
    {
        $host = $this->host();
        foreach ($this->entriesFor($user, $connection) as $entry) {
            if ($this->uriFor($entry) === $uri) {
                return $this->serializeEntry($entry, $host);
            }
        }

        return null;
    }

    /**
     * Serialisiert einen Kalendereintrag in ein CalDAV-Objekt.
     */
    private function serializeEntry(CalendarEntry $entry, string $host): CalendarObjectData
    {
        $uri = $this->uriFor($entry);
        $calendarData = $this->serializer->serializeEntryWithUid(
            $entry->toCalendarEntryData(),
            $this->uidFor($entry, $host),
            $entry->created_at,
            $entry->updated_at,
            $entry->revision,
        );
        $etag = $this->serializer->etag($calendarData);
        $updatedAt = $entry->updated_at;
        $lastModified = $updatedAt instanceof CarbonInterface
            ? (int) $updatedAt->timestamp
            : (int) $entry->starts_at->timestamp;

        return new CalendarObjectData($uri, $calendarData, $etag, $lastModified);
    }

    /**
     * Liefert die für eine Verbindung autorisierten Kalendereinträge.
     *
     * @param  CarbonImmutable|null  $rangeStart  Optionaler Beginn des Zeitraums.
     * @param  CarbonImmutable|null  $rangeEnd  Optionales Ende des Zeitraums.
     * @return list<CalendarEntry>
     */
    public function entriesFor(
        User $user,
        CalendarConnection $connection,
        ?CarbonImmutable $rangeStart = null,
        ?CarbonImmutable $rangeEnd = null,
    ): array {
        $userId = $user->getKey();
        if (! is_int($userId) && ! is_string($userId)) {
            return [];
        }
        $connectionUserId = $connection->user_id;
        if (! is_int($connectionUserId) && ! is_string($connectionUserId)) {
            return [];
        }
        if ((string) $connectionUserId !== (string) $userId) {
            return [];
        }
        $entries = [];
        $serviceIds = [];
        $fromServices = CarbonImmutable::now('Europe/Berlin')->subMonths(12)->startOfDay()->utc();
        $fromEarliest = CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC');
        $farFuture = CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC');
        $includeHidden = $connection->filterFlag('include_hidden');
        $serviceRange = $this->effectiveRange($fromServices, $farFuture, $rangeStart, $rangeEnd);

        if ($serviceRange !== null) {
            [$serviceStart, $serviceEnd] = $serviceRange;
            foreach ($connection->cities as $city) {
                $connectionType = $connection->connectionTypeForCity($city);
                if ($connectionType === 0) {
                    continue;
                }
                $query = new CalendarQuery(
                    start: $serviceStart,
                    end: $serviceEnd,
                    sourceTypes: ['service'],
                    cityIds: $this->expandCityIds([$city->id]),
                    userIds: $connectionType === CalendarConnection::CONNECTION_TYPE_OWN ? [$userId] : null,
                    visibilities: $includeHidden ? null : [CalendarEntryVisibility::PUBLIC],
                    includeRecurring: true,
                );
                foreach ($this->feeds->query($user, $query) as $entry) {
                    if ($entry->source_type !== 'service') {
                        continue;
                    }
                    if (($entry->metadata['event_class'] ?? 'service') !== 'service') {
                        continue;
                    }
                    $entries[$entry->uuid] = $entry;
                    $serviceIds[(string) $entry->source_id] = true;
                }
            }
        }

        $absenceRange = $this->effectiveRange($fromEarliest, $farFuture, $rangeStart, $rangeEnd);
        if ($connection->filterFlag('include_vacations') && $absenceRange !== null) {
            $absenceQuery = new CalendarQuery(
                start: $absenceRange[0],
                end: $absenceRange[1],
                sourceTypes: ['absence'],
                userIds: [$userId],
            );
            $cutoff = CarbonImmutable::now('Europe/Berlin')->subYear()->utc();
            foreach ($this->feeds->query($user, $absenceQuery) as $entry) {
                if ($entry->source_type !== 'absence') {
                    continue;
                }
                $ownerId = $entry->metadata['user_id'] ?? null;
                $ownerIsAbsent = (is_int($ownerId) || is_string($ownerId)) && (string) $ownerId === (string) $userId;
                $isReplacement = false;
                foreach ($entry->users as $participant) {
                    $participantId = $participant->getKey();
                    $pivot = $participant->getRelation('pivot');
                    $role = $pivot instanceof Pivot ? $pivot->getAttribute('role') : null;
                    if ((is_int($participantId) || is_string($participantId))
                        && (string) $participantId === (string) $userId
                        && $role === 'replacement') {
                        $isReplacement = true;
                        break;
                    }
                }
                if ($ownerIsAbsent) {
                    if ($entry->ends_at <= $cutoff) {
                        continue;
                    }
                } elseif (! $isReplacement) {
                    continue;
                }
                $entries[$entry->uuid] = $entry;
            }
        }

        $includeAlternate = $connection->filterFlag('include_alternate');
        $includeAnniversaries = $connection->filterFlag('include_rite_anniversaries');
        $riteRange = $this->effectiveRange($fromEarliest, $farFuture, $rangeStart, $rangeEnd);
        if (($includeAlternate || $includeAnniversaries) && $serviceIds !== [] && $riteRange !== null) {
            $riteQuery = new CalendarQuery(
                start: $riteRange[0],
                end: $riteRange[1],
                sourceTypes: ['baptism', 'funeral', 'wedding'],
            );
            foreach ($this->feeds->query($user, $riteQuery) as $entry) {
                $serviceId = $entry->metadata['service_id'] ?? null;
                if (! (is_int($serviceId) || is_string($serviceId)) || ! isset($serviceIds[(string) $serviceId])) {
                    continue;
                }
                if ($entry->source_key === 'prep' && ! $includeAlternate) {
                    continue;
                }
                if ($entry->source_key === 'anniv' && ! $includeAnniversaries) {
                    continue;
                }
                $entries[$entry->uuid] = $entry;
            }
        }

        return array_values($entries);
    }

    /**
     * Ermittelt den wirksamen Abfragezeitraum aus Standardgrenzen und Filter.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    private function effectiveRange(
        CarbonImmutable $defaultStart,
        CarbonImmutable $defaultEnd,
        ?CarbonImmutable $rangeStart,
        ?CarbonImmutable $rangeEnd,
    ): ?array {
        $start = $rangeStart !== null && $rangeStart->greaterThan($defaultStart) ? $rangeStart : $defaultStart;
        $end = $rangeEnd !== null && $rangeEnd->lessThan($defaultEnd) ? $rangeEnd : $defaultEnd;

        return $end > $start ? [$start, $end] : null;
    }

    /**
     * Erweitert Organisationsgemeinden auf ihre Tochtergemeinden.
     *
     * @param  list<int|string>  $cityIds  Gemeinde-IDs.
     * @return list<int|string>
     */
    private function expandCityIds(array $cityIds): array
    {
        $expanded = [];
        $organizationIds = [];
        foreach (City::query()->whereIn('id', $cityIds)->get() as $city) {
            $expanded[] = $city->id;
            if ((bool) $city->is_org) {
                $organizationIds[] = $city->id;
            }
        }
        if ($organizationIds !== []) {
            foreach (City::query()->whereIn('parent_id', $organizationIds)->pluck('id') as $childId) {
                if (is_int($childId) || is_string($childId)) {
                    $expanded[] = $childId;
                }
            }
        }

        return array_values(array_unique($expanded));
    }

    /**
     * Liefert die Legacy-URI eines Kalendereintrags.
     */
    private function uriFor(CalendarEntry $entry): string
    {
        return $this->legacyBase($entry).'.ics';
    }

    /**
     * Liefert die Legacy-UID eines Kalendereintrags.
     */
    private function uidFor(CalendarEntry $entry, string $host): string
    {
        $base = $this->legacyBase($entry);
        if ($entry->source_type === 'service' && $entry->source_key !== ''
            && ! str_starts_with($entry->source_key, 'add-')) {
            $base = 'App-Models-Service--'.$entry->source_id;
        }

        return $base.'@'.$host;
    }

    /**
     * Erzeugt den Legacy-Klassen-Präfix samt Quellschlüssel.
     */
    private function legacyBase(CalendarEntry $entry): string
    {
        $classPrefix = match ($entry->source_type) {
            'service' => 'App-Models-Service',
            'absence' => 'App-Models-Leave-Absence',
            'baptism' => 'App-Models-Rites-Baptism',
            'funeral' => 'App-Models-Rites-Funeral',
            'wedding' => 'App-Models-Rites-Wedding',
            default => 'App-Models-'.str_replace(' ', '-', ucwords(str_replace('_', ' ', $entry->source_type))),
        };
        $base = $classPrefix.'--'.$entry->source_id;
        if ($entry->source_key !== '') {
            $base .= '--'.$entry->source_key;
        }

        return $base;
    }

    /**
     * Liefert den stabilen Domain-Suffix der Legacy-UIDs.
     */
    private function host(): string
    {
        $configuredUrl = config('app.url');
        $url = is_string($configuredUrl) && $configuredUrl !== '' ? $configuredUrl : url('/');
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : 'pfarrplaner';
    }
}
