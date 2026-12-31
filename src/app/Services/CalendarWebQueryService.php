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

namespace App\Services;

use App\Calendar\Data\CalendarQuery;
use App\Calendar\Services\CalendarAccessService;
use App\Calendar\Services\CalendarProjectionService;
use App\Calendar\Services\CalendarQueryService;
use App\Http\Resources\Calendar\CalendarAbsenceResource;
use App\Http\Resources\Calendar\CalendarMonthServiceResource;
use App\Models\Calendar\CalendarEntry;
use App\Models\Calendar\Day;
use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Erzeugt die Webkalender-Monatsdaten auf Basis des zentralen CalendarQueryService.
 */
class CalendarWebQueryService
{
    /**
     * Erzeugt den Dienst mit Projektion, Abfrage und Zugriffskontrolle.
     */
    public function __construct(
        private readonly CalendarProjectionService $projection,
        private readonly CalendarQueryService $queries,
        private readonly CalendarAccessService $access,
    ) {}

    /**
     * Liefert die kompakte Monatsnutzlast für den internen Webkalender.
     *
     * @return array<string, mixed>
     */
    public function buildMonthPayload(Carbon $date, User $user): array
    {
        $this->ensureProjected('service');
        $this->ensureProjected('absence');

        $monthStart = $date->copy()->firstOfMonth()->startOfDay();
        $monthEnd = $date->copy()->endOfMonth()->endOfDay();
        $query = new CalendarQuery(
            start: CarbonImmutable::instance($monthStart)->utc(),
            end: CarbonImmutable::instance($monthEnd)->addSecond()->utc(),
            types: ['service', 'absence'],
        );
        $entries = $this->queries->query($query, $this->access->forUser($user));
        $serviceIds = [];
        $absenceIds = [];
        foreach ($entries as $entry) {
            if ($entry->source_type === 'service') {
                $serviceIds[] = $entry->source_id;
            } elseif ($entry->source_type === 'absence') {
                $absenceIds[] = $entry->source_id;
            }
        }

        $services = $this->loadServices($serviceIds, $user, $date);
        $dateValues = [];
        foreach ($services as $service) {
            if ($service->date !== null) {
                $dateValues[] = $service->date->format('Y-m-d');
            }
        }
        /** @var Collection<int, string> $dates */
        $dates = new Collection(array_values(array_unique($dateValues)));
        $dates = CalendarService::addMissingDefaultDays($date->copy(), $dates);
        $days = $this->initializeMonthDayMap($dates, $date);
        $this->addServicesToDays($days, $services, $user);
        $absences = $this->loadAbsences($absenceIds, $monthStart, $monthEnd);
        $this->addAbsencesToDays($days, $absences, $monthStart, $monthEnd);

        return [
            'data' => $days,
            'loadedDate' => $date->format('Y-m'),
            'returnRoute' => RedirectorService::backRoute(),
        ];
    }

    /**
     * Liefert die Tagesdaten der Einzelansicht auf Basis autorisierter Einträge.
     *
     * @return array{services: EloquentCollection<int, Service>, absences: EloquentCollection<int, Absence>}
     */
    public function buildSingleDayPayload(Carbon $day, City $city, User $user): array
    {
        $start = $day->copy()->startOfDay();
        $end = $start->copy()->addDay();
        $serviceIds = $this->authorizedSourceIds('service', $start, $end, $user);
        $absenceIds = $this->authorizedSourceIds('absence', $start, $end, $user);

        return [
            'services' => $this->loadDayServices($serviceIds, $start, $city),
            'absences' => $this->loadAbsences($absenceIds, $start, $start->copy()->endOfDay(), false),
        ];
    }

    /**
     * Liefert die autorisierten Gottesdienste einer Gemeinde für einen Monat.
     *
     * @return EloquentCollection<int, Service>
     */
    public function buildCityMonthServices(City $city, Carbon $month, User $user): EloquentCollection
    {
        $start = $month->copy()->firstOfMonth()->startOfDay();
        $end = $start->copy()->addMonth();
        $ids = $this->authorizedSourceIds('service', $start, $end, $user);
        if ($ids === []) {
            return new EloquentCollection;
        }

        /** @var EloquentCollection<int, Service> $services */
        $services = Service::query()->with([
            'city',
            'location',
            'day',
            'baptisms',
            'funerals',
            'weddings',
            'participants',
            'pastors',
            'organists',
            'sacristans',
            'otherParticipants',
            'participantsWithMinistry',
            'liturgyBlocks',
        ])->whereIn('id', $ids)
            ->inCities([$city->id])
            ->inMonthByDate($start)
            ->ordered()
            ->get();

        return $services;
    }

    /**
     * Liefert die autorisierten Gottesdienste für die Schnellauswahl.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function buildQuickPickServices(Carbon $date, User $user): Collection
    {
        $start = $date->copy()->setTime(0, 0, 0);
        $ids = $this->authorizedSourceIds('service', $start, $start->copy()->addDay(), $user);
        if ($ids === []) {
            return new Collection;
        }
        $writableCityIds = $user->writableCities->pluck('id')->all();
        if ($writableCityIds === []) {
            return new Collection;
        }

        /** @var EloquentCollection<int, Service> $services */
        $services = Service::query()->with([
            'city',
            'location',
            'day',
            'baptisms',
            'funerals',
            'weddings',
            'participants',
            'pastors',
            'organists',
            'sacristans',
            'otherParticipants',
            'participantsWithMinistry',
            'liturgyBlocks',
        ])->whereIn('id', $ids)
            ->inCities($writableCityIds)
            ->startingFrom($start)
            ->endingAt($start->copy()->endOfDay())
            ->ordered()
            ->get();

        /** @var Collection<int, array<string, mixed>> $result */
        $result = new Collection;
        foreach ($services as $service) {
            $row = [
                'id' => $service->id,
                'slug' => $service->slug,
                'title' => $service->title,
                'date' => $service->date,
                'location_id' => $service->location_id,
                'city_id' => $service->city_id,
                'special_location' => $service->special_location,
                'timeText' => $service->timeText(),
                'titleText' => $service->titleText(),
                'locationText' => $service->locationText(),
            ];
            $result->push($row);
        }

        return $result;
    }

    /**
     * Liefert die autorisierten Gottesdienst-IDs eines Kalendertags in einer Gemeinde.
     *
     * @return list<int|string>
     */
    public function buildDayServiceIds(Day $day, City $city, User $user): array
    {
        $date = $day->date;
        if (! $date instanceof CarbonInterface) {
            return [];
        }
        $start = Carbon::instance($date)->startOfDay();
        $ids = $this->authorizedSourceIds('service', $start, $start->copy()->addDay(), $user);
        if ($ids === []) {
            return [];
        }
        $result = [];
        foreach (Service::select('id')
            ->whereIn('id', $ids)
            ->where('city_id', $city->id)
            ->where('day_id', $day->id)
            ->orderBy('time')
            ->pluck('id') as $id) {
            if (is_int($id) || is_string($id)) {
                $result[] = $id;
            }
        }

        return $result;
    }

    /**
     * Liefert die autorisierten Gottesdienste eines Kalendertags.
     *
     * @return EloquentCollection<int, Service>
     */
    public function buildDayServices(Day $day, City $city, User $user): EloquentCollection
    {
        $date = $day->date;
        if (! $date instanceof CarbonInterface) {
            return new EloquentCollection;
        }
        $start = Carbon::instance($date)->startOfDay();
        $ids = $this->buildDayServiceIds($day, $city, $user);
        if ($ids === []) {
            return new EloquentCollection;
        }

        /** @var EloquentCollection<int, Service> $services */
        $services = Service::query()->with([
            'city',
            'location',
            'day',
            'baptisms',
            'funerals',
            'weddings',
            'participants',
            'pastors',
            'organists',
            'sacristans',
            'otherParticipants',
            'participantsWithMinistry',
            'liturgyBlocks',
        ])->whereIn('id', $ids)
            ->where('day_id', $day->id)
            ->inCities([$city->id])
            ->orderBy('time')
            ->get();

        return $services;
    }

    /**
     * Liefert autorisierte Gottesdienst-Quell-IDs in einem Zeitraum.
     *
     * @return list<string>
     */
    public function authorizedServiceSourceIds(Carbon $start, Carbon $end, User $user): array
    {
        return $this->authorizedSourceIds('service', $start, $end, $user);
    }

    /**
     * Stellt sicher, dass ein Quelltyp im Read Model projiziert wurde.
     */
    private function ensureProjected(string $sourceType): void
    {
        if (! CalendarEntry::query()->where('source_type', $sourceType)->exists()) {
            $this->projection->projectAll($sourceType);
        }
    }

    /**
     * Liefert die Quell-IDs autorisierter Einträge eines Quelltyps.
     *
     * @return list<string>
     */
    private function authorizedSourceIds(string $sourceType, Carbon $start, Carbon $end, User $user): array
    {
        $this->ensureProjected($sourceType);
        $entries = $this->queries->query(new CalendarQuery(
            start: CarbonImmutable::instance($start)->utc(),
            end: CarbonImmutable::instance($end)->utc(),
            sourceTypes: [$sourceType],
        ), $this->access->forUser($user));
        $ids = [];
        foreach ($entries as $entry) {
            if ($entry->source_type === $sourceType && $entry->source_id !== '') {
                $ids[] = $entry->source_id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Lädt die durch die zentrale Abfrage autorisierten Gottesdienste eines Tages.
     *
     * @param  list<string>  $serviceIds  Autorisierte Quell-IDs.
     * @return EloquentCollection<int, Service>
     */
    private function loadDayServices(array $serviceIds, Carbon $day, City $city): EloquentCollection
    {
        if ($serviceIds === []) {
            return new EloquentCollection;
        }

        /** @var EloquentCollection<int, Service> $services */
        $services = Service::query()->with([
            'city',
            'location',
            'day',
            'baptisms',
            'funerals',
            'weddings',
            'participants',
            'pastors',
            'organists',
            'sacristans',
            'otherParticipants',
            'participantsWithMinistry',
            'liturgyBlocks',
        ])->whereIn('id', $serviceIds)
            ->whereDate('date', $day)
            ->inCities([$city->id])
            ->orderBy('time')
            ->get();

        return $services;
    }

    /**
     * Lädt die durch die zentrale Abfrage autorisierten Gottesdienste gebündelt.
     *
     * @param  list<string>  $serviceIds  Autorisierte Quell-IDs.
     * @return EloquentCollection<int, Service>
     */
    private function loadServices(array $serviceIds, User $user, Carbon $date): EloquentCollection
    {
        if ($serviceIds === []) {
            return new EloquentCollection;
        }
        /** @var EloquentCollection<int, Service> $services */
        $services = Service::setEagerLoads([])->with([
            'location:id,name,default_time,city_id',
            'city:id,name,youtube_channel_url,default_ministries',
            'participants:id,first_name,last_name,title',
            'pastors',
            'baptisms:id,service_id,candidate_name',
            'funerals:id,service_id,buried_name,type',
            'weddings:id,service_id,spouse1_name,spouse1_birth_name,spouse2_name,spouse2_birth_name',
            'relatedCities:id',
        ])->whereIn('id', $serviceIds)
            ->inCities($user->visibleCities()->get())
            ->inMonthByDate($date)
            ->servicesOnly()
            ->ordered()
            ->get();
        $services->each(function (Service $service): void {
            $service->setAttribute('participantText', $this->buildParticipantText($service));
        });

        return $services;
    }

    /**
     * Lädt die durch die zentrale Abfrage autorisierten Abwesenheiten gebündelt.
     *
     * @param  list<string>  $absenceIds  Autorisierte Quell-IDs.
     * @param  bool  $onlyShownInCalendar  Ob nur im Kalender anzuzeigende Abwesenheiten geladen werden.
     * @return EloquentCollection<int, Absence>
     */
    private function loadAbsences(
        array $absenceIds,
        Carbon $monthStart,
        Carbon $monthEnd,
        bool $onlyShownInCalendar = true,
    ): EloquentCollection {
        if ($absenceIds === []) {
            return new EloquentCollection;
        }

        $query = Absence::setEagerLoads([])->with([
            'user' => function (BelongsTo $query): void {
                /** @var Builder<User> $relationQuery */
                $relationQuery = $query->getQuery();
                $relationQuery->setEagerLoads([])->with([]);
            },
            'replacements.users' => function (BelongsToMany $query): void {
                /** @var Builder<User> $relationQuery */
                $relationQuery = $query->getQuery();
                $relationQuery->setEagerLoads([])->with([]);
            },
        ])->whereIn('id', $absenceIds)
            ->byPeriod($monthStart, $monthEnd);
        if ($onlyShownInCalendar) {
            $query->showInCalendar();
        }
        /** @var EloquentCollection<int, Absence> $absences */
        $absences = $query->get();

        return $absences;
    }

    /**
     * Initialisiert die Tagesstruktur inklusive liturgischer Angaben.
     *
     * @param  Collection<int, string>  $dates  Zu berücksichtigende Daten.
     * @return array<string, array{date: string, liturgy: array<string, mixed>, absences: list<mixed>, services: array<int|string, list<mixed>>}>
     */
    private function initializeMonthDayMap(Collection $dates, Carbon $date): array
    {
        $days = [];
        /** @var array{Tage?: array<string, list<array<string, mixed>>>} $liturgyYear */
        $liturgyYear = LiturgyService::getYear($date->year);
        $liturgyDays = $liturgyYear['Tage'] ?? [];
        foreach ($dates as $rawDate) {
            $dayDate = Carbon::parse($rawDate)->startOfDay();
            $liturgy = $liturgyDays[$dayDate->format('Y-m-d')] ?? [];
            $primaryLiturgy = $liturgy[0] ?? [];
            $days[$dayDate->format('Y-m-d')] = [
                'date' => $dayDate->format('Y-m-d'),
                'liturgy' => isset($primaryLiturgy['Bezeichnung']) ? [
                    'title' => $primaryLiturgy['Bezeichnung'],
                    'litColor' => $primaryLiturgy['CSS-Farbe'],
                    'feastCircleName' => $primaryLiturgy['Festkreis'],
                    'perikope' => $primaryLiturgy['Predigt'],
                ] : [],
                'absences' => [],
                'services' => [],
            ];
        }
        ksort($days);

        return $days;
    }

    /**
     * Ordnet die autorisierten Gottesdienste den Tagen und Gemeinden zu.
     *
     * @param  array<string, array{date: string, liturgy: array<string, mixed>, absences: list<mixed>, services: array<int|string, list<mixed>>}>  $days  Tagesstruktur.
     * @param  Collection<int, Service>  $services  Autorisierte Gottesdienste.
     */
    private function addServicesToDays(array &$days, Collection $services, User $user): void
    {
        $user->load('visibleCities');
        /** @var Service $service */
        foreach ($services as $service) {
            $date = $service->date;
            if ($date === null) {
                continue;
            }
            $dayKey = $date->format('Y-m-d');
            if (! isset($days[$dayKey])) {
                continue;
            }
            /** @var Collection<int, int|string> $cityIds */
            $cityIds = collect([$service->city_id])
                ->merge($service->relatedCities->pluck('id'))
                ->unique()
                ->values();
            $gate = Gate::forUser($user);
            $canUpdate = $gate->allows('update', $service);
            $canClaimPredicant = ! $canUpdate && $gate->allows('claimPredicant', $service);
            $service->setAttribute('can_self_assign', $canUpdate || $canClaimPredicant);
            $service->setAttribute('self_assign_via_predicant_claim', $canClaimPredicant);
            $resource = (new CalendarMonthServiceResource($service))->resolve();
            foreach ($cityIds as $cityId) {
                if (! is_int($cityId) && ! is_string($cityId)) {
                    continue;
                }
                if (! isset($days[$dayKey]['services'][$cityId])) {
                    $days[$dayKey]['services'][$cityId] = [];
                }
                $days[$dayKey]['services'][$cityId][] = $resource;
            }
        }
    }

    /**
     * Ordnet Abwesenheiten allen betroffenen Tagen innerhalb des Monats zu.
     *
     * @param  array<string, array{date: string, liturgy: array<string, mixed>, absences: list<mixed>, services: array<int|string, list<mixed>>}>  $days  Tagesstruktur.
     * @param  Collection<int, Absence>  $absences  Autorisierte Abwesenheiten.
     */
    private function addAbsencesToDays(
        array &$days,
        Collection $absences,
        Carbon $monthStart,
        Carbon $monthEnd,
    ): void {
        /** @var Absence $absence */
        foreach ($absences as $absence) {
            $currentDate = $absence->from->copy()->startOfDay()->max($monthStart->copy());
            $lastDate = $absence->to->copy()->endOfDay()->min($monthEnd->copy());
            $resource = (new CalendarAbsenceResource($absence))->resolve();
            while ($currentDate <= $lastDate) {
                $dayKey = $currentDate->format('Y-m-d');
                if (isset($days[$dayKey])) {
                    $existing = $days[$dayKey]['absences'] ?? [];
                    if (! is_array($existing)) {
                        $existing = [];
                    }
                    $existing[] = $resource;
                    $days[$dayKey]['absences'] = $existing;
                }
                $currentDate->addDay();
            }
        }
    }

    /**
     * Erzeugt kompakte Teilnehmertexte für eine Gottesdienstkarte.
     *
     * @return array<string, string>
     */
    private function buildParticipantText(Service $service): array
    {
        $result = [];
        foreach ($service->participants->groupBy('pivot.category') as $category => $participants) {
            if (! is_int($category) && ! is_string($category)) {
                continue;
            }
            $result[(string) $category] = $participants->map(function (User $participant): string {
                $name = trim(implode(' ', array_filter([
                    $participant->title,
                    $participant->first_name,
                    $participant->last_name,
                ], static fn (?string $part): bool => $part !== null && $part !== '')));

                return $name !== '' ? $name : $participant->name;
            })->join(' | ');
        }

        return $result;
    }
}
