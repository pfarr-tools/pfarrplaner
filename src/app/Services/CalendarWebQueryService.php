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
use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Models\Service;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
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
        if (! CalendarEntry::query()->where('source_type', 'service')->exists()) {
            $this->projection->projectAll('service');
        }
        if (! CalendarEntry::query()->where('source_type', 'absence')->exists()) {
            $this->projection->projectAll('absence');
        }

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
     * @return EloquentCollection<int, Absence>
     */
    private function loadAbsences(array $absenceIds, Carbon $monthStart, Carbon $monthEnd): EloquentCollection
    {
        if ($absenceIds === []) {
            return new EloquentCollection;
        }

        /** @var EloquentCollection<int, Absence> $absences */
        $absences = Absence::setEagerLoads([])->with([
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
            ->byPeriod($monthStart, $monthEnd)
            ->showInCalendar()
            ->get();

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
