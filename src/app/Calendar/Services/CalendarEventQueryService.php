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

namespace App\Calendar\Services;

use App\Calendar\Data\CalendarAccessContext;
use App\Calendar\Data\CalendarQuery;
use App\Calendar\Data\RecurrenceOccurrence;
use App\Models\Calendar\CalendarEntry;
use App\Models\Calendar\Occurence;
use App\Models\Leave\Absence;
use App\Models\Places\City;
use App\Models\Scopes\ServicesOnlyScope;
use App\Models\Service;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Bereitet autorisierte Kalendereinträge für Embeds, Exporte und Berichte auf.
 *
 * Die Autorisierung und Filterung erfolgt ausschließlich über das Calendar
 * Read Model und den CalendarQueryService. Erst danach werden die
 * fachlichen Quellmodelle für die vorhandenen Ausgabeformate geladen und
 * Serienvorkommen über den zentralen RecurrenceService aufgelöst.
 */
class CalendarEventQueryService
{
    /**
     * Standardbeziehungen für die Ausgabe von Gottesdiensten und Terminen.
     *
     * @var list<string>
     */
    public const DEFAULT_SERVICE_RELATIONS = [
        'city',
        'location',
        'location.city',
        'participants',
        'pastors',
        'organists',
        'sacristans',
        'otherParticipants',
        'liturgyBlocks',
        'baptisms',
        'funerals',
        'weddings',
        'tags',
        'adConfigs',
    ];

    /**
     * Standardbeziehungen für die Ausgabe von Abwesenheiten.
     *
     * @var list<string>
     */
    public const DEFAULT_ABSENCE_RELATIONS = [
        'user',
        'replacements.users',
    ];

    /**
     * Injiziert Projektion, Read-Model-Abfrage, Serienexpansion und Materialisierung.
     */
    public function __construct(
        private readonly CalendarProjectionService $projection,
        private readonly CalendarQueryService $queries,
        private readonly RecurrenceService $recurrences,
        private readonly RecurrenceMaterializationService $materializer,
    ) {}

    /**
     * Liefert autorisierte Gottesdienste und Termine für eine Listenausgabe.
     *
     * @param  list<string>|null  $relations  Zusätzliche Eloquent-Beziehungen.
     * @param  (Closure(Service): bool)|null  $filter  Optionaler Quellfilter nach der Autorisierung.
     * @return EloquentCollection<int, Service>
     */
    public function services(
        CalendarQuery $query,
        CalendarAccessContext $context,
        ?array $relations = null,
        ?Closure $filter = null,
        bool $descending = false,
        ?int $limit = null,
        ?CarbonInterface $displayableAt = null,
        int $offset = 0,
        bool $includeDefaultRelations = true,
    ): EloquentCollection {
        $this->projection->ensureProjected(['service']);
        if ($limit !== null && $limit <= 0) {
            return new EloquentCollection;
        }
        $expandedQuery = $this->expandCityFilter($query);
        $needsPostFilter = $filter !== null || $displayableAt !== null;
        $result = [];
        $seen = 0;
        $dbOffset = $needsPostFilter ? 0 : max(0, $offset);
        $requiredOffset = $needsPostFilter ? max(0, $offset) : 0;
        $batchSize = $limit;
        $processedKeys = [];

        while (true) {
            $entries = $this->queries->query(
                $expandedQuery,
                $context,
                $batchSize,
                $dbOffset,
                $descending,
            );
            if ($entries->isEmpty()) {
                break;
            }
            $serviceIds = $this->serviceIds($entries);
            if ($serviceIds === []) {
                if ($batchSize === null || $entries->count() < $batchSize) {
                    break;
                }
                $dbOffset += $entries->count();

                continue;
            }
            $models = $this->loadServices(
                $serviceIds,
                $relations,
                $displayableAt,
                $includeDefaultRelations,
            );
            foreach ($entries as $entry) {
                if ($entry->source_type !== 'service' || $entry->source_id === '') {
                    continue;
                }
                $key = (string) $entry->source_id;
                if (isset($processedKeys[$key])) {
                    continue;
                }
                $processedKeys[$key] = true;
                $service = $models->get($key);
                if (! $service instanceof Service) {
                    continue;
                }
                if ($filter !== null && ! $filter($service)) {
                    continue;
                }
                if ($displayableAt !== null && ! $this->isDisplayable($service, $displayableAt)) {
                    continue;
                }
                if ($seen < $requiredOffset) {
                    $seen++;

                    continue;
                }
                $result[$key] = $service;
                if ($limit !== null && count($result) >= $limit) {
                    break;
                }
            }
            if ($limit !== null && count($result) >= $limit) {
                break;
            }
            if ($batchSize === null || $entries->count() < $batchSize) {
                break;
            }
            $dbOffset += $entries->count();
        }

        return new EloquentCollection(array_values($result));
    }

    /**
     * Liefert einen einzelnen autorisierten Gottesdienst für direkte ID-Abfragen.
     *
     * @param  list<string>|null  $relations  Zusätzliche Eloquent-Beziehungen.
     */
    public function serviceById(
        int|string $id,
        CalendarAccessContext $context,
        ?array $relations = null,
        bool $includeDefaultRelations = true,
    ): ?Service {
        $this->projection->ensureProjected(['service']);
        $entries = $this->queries->findBySource('service', (string) $id, $context);
        if ($entries->isEmpty()) {
            return null;
        }
        $model = $this->loadServices([(string) $id], $relations, null, $includeDefaultRelations)->first();

        return $model instanceof Service ? $model : null;
    }

    /**
     * Liefert autorisierte Serienvorkommen im angefragten Zeitraum.
     *
     * @param  list<string>|null  $relations  Zusätzliche Eloquent-Beziehungen.
     * @param  (Closure(Service): bool)|null  $serviceFilter  Optionaler Quellfilter vor der Expansion.
     * @param  (Closure(Occurence): bool)|null  $occurrenceFilter  Optionaler Filter je Vorkommen.
     * @param  bool  $ensureMaterializedIds  Fehlende materialisierte Zeilen bedarfsgerecht anlegen.
     * @return EloquentCollection<int, Occurence>
     */
    public function occurrences(
        CalendarQuery $query,
        CalendarAccessContext $context,
        ?array $relations = null,
        ?Closure $serviceFilter = null,
        ?Closure $occurrenceFilter = null,
        ?CarbonInterface $displayableAt = null,
        bool $descending = false,
        ?int $limit = null,
        bool $ensureMaterializedIds = false,
    ): EloquentCollection {
        $this->projection->ensureProjected(['service']);
        $entries = $this->queries->query(
            $this->expandCityFilter($query)->withIncludeRecurring(true),
            $context,
        );
        $serviceIds = $this->serviceIds($entries);
        if ($serviceIds === []) {
            return new EloquentCollection;
        }
        $models = $this->loadServices($serviceIds, $relations, $displayableAt);
        $materialized = $this->materializedOccurrenceIds($serviceIds, $query);
        $maximum = $this->maxOccurrences();
        $rows = [];
        foreach ($models as $service) {
            if ($serviceFilter !== null && ! $serviceFilter($service)) {
                continue;
            }
            if ($displayableAt !== null && ! $this->isDisplayable($service, $displayableAt)) {
                continue;
            }
            $expansion = $this->recurrences->expand($service, $query->start, $query->end, $maximum);
            foreach ($expansion->occurrences as $occurrence) {
                $serviceKey = $service->getKey();
                $serviceKeyText = is_int($serviceKey) || is_string($serviceKey) ? (string) $serviceKey : '';
                $occurrenceKey = $this->occurrenceKey(
                    $serviceKeyText,
                    $occurrence->startsAt,
                    $occurrence->endsAt,
                );
                $startKey = $serviceKeyText.'|'.$occurrence->startsAt->utc()->format('Y-m-d H:i:s');
                $keyLookup = $serviceKeyText.'|'.$occurrence->recurrenceId;
                $materializedId = $materialized['key'][$keyLookup]
                    ?? $materialized['exact'][$occurrenceKey]
                    ?? $materialized['start'][$startKey]
                    ?? null;
                if ($materializedId === null && $ensureMaterializedIds) {
                    $stored = $this->materializer->ensureOccurrence($service, $occurrence);
                    $storedId = $stored->getKey();
                    if (is_int($storedId) || is_string($storedId)) {
                        $materializedId = $storedId;
                    }
                }
                $item = $this->buildOccurrence($service, $occurrence, $materializedId);
                if ($occurrenceFilter !== null && ! $occurrenceFilter($item)) {
                    continue;
                }
                $start = $occurrence->startsAt->getTimestamp();
                $rows[] = [$start, $serviceKeyText, $occurrence->recurrenceId, $item];
            }
        }
        usort($rows, static function (array $left, array $right): int {
            /** @var array{0: int, 1: string, 2: string, 3: Occurence} $left */
            /** @var array{0: int, 1: string, 2: string, 3: Occurence} $right */
            return [$left[0], $left[1], $left[2]] <=> [$right[0], $right[1], $right[2]];
        });
        if ($descending) {
            $rows = array_reverse($rows);
        }
        if ($limit !== null) {
            $rows = array_slice($rows, 0, max(0, $limit));
        }
        $items = [];
        foreach ($rows as $row) {
            $items[] = $row[3];
        }

        return new EloquentCollection($items);
    }

    /**
     * Liefert autorisierte Abwesenheiten im angefragten Zeitraum.
     *
     * @param  list<string>|null  $relations  Zusätzliche Eloquent-Beziehungen.
     * @return EloquentCollection<int, Absence>
     */
    public function absences(
        CalendarQuery $query,
        CalendarAccessContext $context,
        ?array $relations = null,
    ): EloquentCollection {
        $this->projection->ensureProjected(['absence']);
        $entries = $this->queries->query($this->expandCityFilter($query), $context);
        $orderedEntries = $entries;
        $ids = [];
        foreach ($orderedEntries as $entry) {
            if ($entry->source_type === 'absence' && $entry->source_id !== '' && ! isset($ids[(string) $entry->source_id])) {
                $ids[(string) $entry->source_id] = true;
            }
        }
        if ($ids === []) {
            return new EloquentCollection;
        }
        $relations = array_values(array_unique(array_merge(
            self::DEFAULT_ABSENCE_RELATIONS,
            $relations ?? [],
        )));
        $models = Absence::query()
            ->with($relations)
            ->whereIn('id', array_keys($ids))
            ->get()
            ->keyBy(static function (Absence $absence): string {
                $id = $absence->getKey();

                return is_int($id) || is_string($id) ? (string) $id : '';
            });
        $result = [];
        foreach ($orderedEntries as $entry) {
            if ($entry->source_type !== 'absence' || $entry->source_id === '') {
                continue;
            }
            $key = (string) $entry->source_id;
            $absence = $models->get($key);
            if ($absence instanceof Absence && ! isset($result[$key])) {
                $result[$key] = $absence;
            }
        }

        return new EloquentCollection(array_values($result));
    }

    /**
     * Erweitert Organisationsgemeinden auf ihre zugeordneten Tochtergemeinden.
     */
    private function expandCityFilter(CalendarQuery $query): CalendarQuery
    {
        if ($query->cityIds === null || $query->cityIds === []) {
            return $query;
        }
        $organizationIds = City::query()
            ->whereIn('id', $query->cityIds)
            ->where('is_org', true)
            ->pluck('id')
            ->all();
        if ($organizationIds === []) {
            return $query;
        }
        $childIds = City::query()
            ->whereIn('parent_id', $organizationIds)
            ->pluck('id')
            ->all();
        if ($childIds === []) {
            return $query;
        }
        $expanded = [];
        foreach (array_merge($query->cityIds, $childIds) as $cityId) {
            if (is_int($cityId) || is_string($cityId)) {
                $expanded[(string) $cityId] = $cityId;
            }
        }

        return $query->withCityIds(array_values($expanded));
    }

    /**
     * Ermittelt eindeutige Gottesdienst-Quellkennungen in der Reihenfolge der Einträge.
     *
     * @param  iterable<CalendarEntry>  $entries  Autorisierte Kalendereinträge.
     * @return list<string>
     */
    private function serviceIds(iterable $entries): array
    {
        $ids = [];
        foreach ($entries as $entry) {
            if ($entry->source_type === 'service' && $entry->source_id !== '') {
                $ids[$entry->source_id] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * Lädt die autorisierten Gottesdienste mit Ausgabe- und Filterbeziehungen.
     *
     * @param  list<string>  $serviceIds  Autorisierte Quellkennungen.
     * @param  list<string>|null  $relations  Zusätzliche Eloquent-Beziehungen.
     * @return EloquentCollection<string, Service>
     */
    private function loadServices(
        array $serviceIds,
        ?array $relations,
        ?CarbonInterface $displayableAt,
        bool $includeDefaultRelations = true,
    ): EloquentCollection {
        $loaded = $includeDefaultRelations
            ? array_values(array_unique(array_merge(
                self::DEFAULT_SERVICE_RELATIONS,
                $relations ?? [],
            )))
            : array_values(array_unique($relations ?? []));
        if ($displayableAt !== null) {
            $loaded[] = 'funerals';
            $loaded = array_values(array_unique($loaded));
        }
        $query = Service::query()
            ->withoutGlobalScope(ServicesOnlyScope::class)
            ->whereIn('id', $serviceIds);
        $query = $includeDefaultRelations ? $query->with($loaded) : $query->withOnly($loaded);
        /** @var EloquentCollection<string, Service> $models */
        $models = $query
            ->get()
            ->keyBy(static function (Service $service): string {
                $id = $service->getKey();

                return is_int($id) || is_string($id) ? (string) $id : '';
            });

        return $models;
    }

    /**
     * Prüft die historische Sichtbarkeitsregel für öffentliche Ausgaben.
     */
    private function isDisplayable(Service $service, CarbonInterface $date): bool
    {
        if ((bool) $service->hidden) {
            return false;
        }
        if (! $service->relationLoaded('funerals')) {
            $service->load('funerals');
        }
        $referenceDay = CarbonImmutable::instance($date)->toDateString();
        foreach ($service->funerals as $funeral) {
            $announcement = $funeral->announcement;
            if ($announcement === null) {
                return false;
            }
            if (CarbonImmutable::instance($announcement)->toDateString() > $referenceDay) {
                return false;
            }
        }

        return true;
    }

    /**
     * Lädt materialisierte Vorkommens-IDs für die legacy-kompatible Ausgabe.
     *
     * @param  list<string>  $serviceIds  Autorisierte Quellkennungen.
     * @return array{
     *     key: array<string, int|string>,
     *     exact: array<string, int|string>,
     *     start: array<string, int|string>
     * }
     */
    private function materializedOccurrenceIds(array $serviceIds, CalendarQuery $query): array
    {
        $materialized = Occurence::query()
            ->whereIn('service_id', $serviceIds)
            ->where('start', '<=', $query->end)
            ->where('end', '>=', $query->start)
            ->get();
        $keys = [];
        $exact = [];
        $start = [];
        foreach ($materialized as $occurrence) {
            $id = $occurrence->getKey();
            if (! is_int($id) && ! is_string($id)) {
                continue;
            }
            $serviceId = $occurrence->service_id;
            $startAt = $occurrence->start;
            $endAt = $occurrence->end;
            if ((! is_int($serviceId) && ! is_string($serviceId))
                || ! $startAt instanceof CarbonInterface
                || ! $endAt instanceof CarbonInterface) {
                continue;
            }
            $serviceKey = (string) $serviceId;
            $recurrenceKey = $occurrence->getAttribute('recurrence_key');
            if (is_string($recurrenceKey) && $recurrenceKey !== '') {
                $keys[$serviceKey.'|'.$recurrenceKey] = $id;
            }
            $exact[$this->occurrenceKey($serviceKey, $startAt, $endAt)] = $id;
            $start[$serviceKey.'|'.$startAt->copy()->utc()->format('Y-m-d H:i:s')] ??= $id;
        }

        return ['key' => $keys, 'exact' => $exact, 'start' => $start];
    }

    /**
     * Bildet den eindeutigen Schlüssel eines Vorkommens für den Materialisierungsabgleich.
     */
    private function occurrenceKey(string $serviceId, CarbonInterface $start, CarbonInterface $end): string
    {
        return $serviceId
            .'|'.$start->copy()->utc()->format('Y-m-d H:i:s')
            .'|'.$end->copy()->utc()->format('Y-m-d H:i:s');
    }

    /**
     * Erzeugt ein legacy-kompatibles Vorkommen mit Quellgottesdienst und Ausnahmen.
     *
     * @param  int|string|null  $materializedId  Kennung der materialisierten Vorkommenszeile.
     */
    private function buildOccurrence(
        Service $service,
        RecurrenceOccurrence $occurrence,
        int|string|null $materializedId = null,
    ): Occurence {
        $start = Carbon::instance($occurrence->startsAt)->utc();
        $end = Carbon::instance($occurrence->endsAt)->utc();
        $event = clone $service;
        $event->setAttribute('original_date', $service->getAttribute('date'));
        $event->setAttribute('date', $start->copy());
        if (! $occurrence->allDay) {
            $event->setAttribute('time', $start->copy()->setTimezone('Europe/Berlin')->format('H:i'));
        }
        $this->applyOverrides($event, $occurrence->overrides);
        $item = new Occurence([
            'service_id' => $service->getKey(),
            'start' => $start,
            'end' => $end,
        ]);
        if ($materializedId !== null) {
            $item->setAttribute('id', $materializedId);
            $item->exists = true;
        }
        $item->setRelation('event', $event);
        $item->setRelation('service', $event);

        return $item;
    }

    /**
     * Übernimmt individuelle Serienüberschreibungen in den Ausgabeklon.
     *
     * @param  array<string, mixed>  $overrides  Überschriebene Eigenschaften.
     */
    private function applyOverrides(Service $event, array $overrides): void
    {
        if (isset($overrides['title']) && is_scalar($overrides['title'])) {
            $event->setAttribute('title', (string) $overrides['title']);
        }
        if (isset($overrides['description']) && is_scalar($overrides['description'])) {
            $event->setAttribute('description', (string) $overrides['description']);
        }
        if (isset($overrides['location']) && is_scalar($overrides['location'])) {
            $event->setAttribute('special_location', (string) $overrides['location']);
        }
    }

    /**
     * Liest das sichere Vorkommenslimit aus der Kalenderkonfiguration.
     */
    private function maxOccurrences(): int
    {
        $value = config('calendar.recurrence_max_occurrences', 5000);

        return is_numeric($value) ? max(1, (int) $value) : 5000;
    }
}
