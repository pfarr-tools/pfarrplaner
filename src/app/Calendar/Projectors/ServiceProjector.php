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

namespace App\Calendar\Projectors;

use App\Calendar\Contracts\CalendarProjector;
use App\Calendar\Data\CalendarEntryData;
use App\Calendar\Enums\CalendarEntryStatus;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Services\RecurrenceService;
use App\Calendar\Support\ReadsModelText;
use App\Models\Calendar\ServiceRecurrenceException;
use App\Models\Scopes\ServicesOnlyScope;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Projiziert Gottesdienste als Haupttermine in das Calendar Read Model.
 *
 * Zusatztermine und Jahrestage von Kasualien gehören zu den jeweiligen
 * Riten-Projectors, damit derselbe Haupttermin nicht doppelt entsteht.
 */
class ServiceProjector implements CalendarProjector
{
    use ReadsModelText;

    /**
     * Injiziert die zentrale Serienexpansion für Ferien-/Feiertagsausschlüsse.
     */
    public function __construct(private readonly RecurrenceService $recurrences) {}

    /**
     * Liefert den stabilen Quellalias des Projectors.
     */
    public function sourceType(): string
    {
        return 'service';
    }

    /**
     * @return list<CalendarEntryData>
     */
    public function projectAll(): array
    {
        $entries = [];
        /** @var Service $service */
        foreach (Service::query()->withoutGlobalScope(ServicesOnlyScope::class)->isNotAgenda()->with([
            'location',
            'city',
            'participants',
            'relatedCities',
            'tags',
            'recurrenceExceptions',
        ])->get() as $service) {
            array_push($entries, ...$this->projectModel($service));
        }

        return $entries;
    }

    /**
     * @return list<CalendarEntryData>
     */
    public function projectSource(string $sourceId): array
    {
        $service = Service::query()->withoutGlobalScope(ServicesOnlyScope::class)->isNotAgenda()->with([
            'location',
            'city',
            'participants',
            'relatedCities',
            'tags',
            'recurrenceExceptions',
        ])->find($sourceId);
        if (! $service instanceof Service) {
            return [];
        }

        return $this->projectModel($service);
    }

    /**
     * Übersetzt einen Gottesdienst samt Serienausnahmen in Kalendereinträge.
     *
     * @return list<CalendarEntryData>
     */
    private function projectModel(Service $service): array
    {
        $date = $service->date;
        if ($date === null) {
            return [];
        }
        $seriesUuid = is_string($service->rrule) && trim($service->rrule) !== ''
            ? 'service-'.$service->id
            : null;
        $exdates = [];
        $exportHorizon = null;
        $exceptionEntries = [];
        $singleOccurrenceCancelled = $seriesUuid === null && $this->isSingleOccurrenceCancelled($service, $date);
        if ($seriesUuid !== null && (
            (bool) ($service->exclude_school_holidays ?? false)
            || (bool) ($service->exclude_public_holidays ?? false)
        )) {
            $exportHorizon = CarbonImmutable::now('Europe/Berlin')
                ->addMonths($this->configInt('calendar.recurrence_horizon_months', 60, 1))
                ->utc();
            $expanded = $this->recurrences->expand(
                $service,
                null,
                $exportHorizon,
                $this->configInt('calendar.recurrence_max_occurrences', 5000, 1),
            );
            foreach ($expanded->excludedRecurrenceIds as $recurrenceId) {
                $exdates[] = $recurrenceId;
            }
        }
        /** @var ServiceRecurrenceException $exception */
        foreach ($service->recurrenceExceptions as $exception) {
            $originalLocal = $this->localRecurrenceId($exception->original_starts_at);
            if ($originalLocal === null) {
                continue;
            }
            if ($seriesUuid !== null && in_array($exception->kind, [
                ServiceRecurrenceException::KIND_CANCEL,
                ServiceRecurrenceException::KIND_MOVE,
            ], true)) {
                $exdates[] = $originalLocal;
            }
            if ($exception->kind === ServiceRecurrenceException::KIND_MOVE
                && $exception->starts_at !== null
                && $exception->ends_at !== null
                && $seriesUuid !== null) {
                $exceptionEntries[] = $this->entryData(
                    $service,
                    $exception->starts_at,
                    $exception->ends_at,
                    'move-'.$exception->id,
                    $seriesUuid,
                    $originalLocal,
                    true,
                    [],
                );
            }
            if ($exception->kind === ServiceRecurrenceException::KIND_OVERRIDE
                && $seriesUuid !== null) {
                $overrides = is_array($exception->overrides) ? $exception->overrides : [];
                $start = $exception->starts_at ?? $exception->original_starts_at;
                $end = $exception->ends_at ?? $exception->original_ends_at;
                if ($end === null) {
                    $end = $start->copy()->addHour();
                }
                $exceptionEntries[] = $this->entryData(
                    $service,
                    $start,
                    $end,
                    'override-'.$exception->id,
                    $seriesUuid,
                    $originalLocal,
                    true,
                    $overrides,
                );
            }
            if ($exception->kind === ServiceRecurrenceException::KIND_ADD
                && $exception->starts_at !== null
                && $exception->ends_at !== null) {
                $exceptionEntries[] = $this->entryData(
                    $service,
                    $exception->starts_at,
                    $exception->ends_at,
                    'add-'.$exception->id,
                    null,
                    null,
                    false,
                    [],
                );
            }
        }
        $entries = $exceptionEntries;
        if (! $singleOccurrenceCancelled) {
            array_unshift($entries, $this->entryData(
                $service,
                $date,
                null,
                '',
                $seriesUuid,
                null,
                false,
                [],
                array_values(array_unique($exdates)),
                $exportHorizon,
            ));
        }

        return $entries;
    }

    /**
     * Prüft, ob der einzige Termin eines nicht wiederkehrenden Dienstes abgesagt ist.
     */
    private function isSingleOccurrenceCancelled(Service $service, CarbonInterface $date): bool
    {
        $originalStart = CarbonImmutable::instance($date)->setTimezone('Europe/Berlin');
        if ((bool) ($service->is_allday ?? false)) {
            $originalStart = $originalStart->startOfDay();
        }
        $originalStartUtc = $originalStart->utc()->format('Y-m-d H:i:s');
        foreach ($service->recurrenceExceptions as $exception) {
            if (! $exception instanceof ServiceRecurrenceException
                || $exception->kind !== ServiceRecurrenceException::KIND_CANCEL
                || $exception->original_starts_at === null) {
                continue;
            }
            if (CarbonImmutable::instance($exception->original_starts_at)->utc()->format('Y-m-d H:i:s') === $originalStartUtc) {
                return true;
            }
        }

        return false;
    }

    /**
     * Erzeugt einen Kalendereintrag für einen Gottesdienst oder eine Serienausnahme.
     *
     * @param  array<string, mixed>  $overrides  Feldüberschreibungen.
     * @param  list<string>  $exdates  Ausgeschlossene Serienvorkommen.
     * @param  CarbonImmutable|null  $exportHorizon  Begrenzung für unsichere Ferien-Exports.
     */
    private function entryData(
        Service $service,
        CarbonInterface $startsAt,
        ?CarbonInterface $endsAt,
        string $sourceKey,
        ?string $seriesUuid,
        ?string $recurrenceId,
        bool $isException,
        array $overrides,
        array $exdates = [],
        ?CarbonImmutable $exportHorizon = null,
    ): CalendarEntryData {
        $allDay = (bool) $service->is_allday;
        $start = CarbonImmutable::instance($startsAt)->setTimezone('Europe/Berlin');
        if ($allDay) {
            $start = $start->startOfDay();
            $end = $start->copy()->addDay();
        } else {
            $end = $endsAt !== null
                ? CarbonImmutable::instance($endsAt)->setTimezone('Europe/Berlin')
                : $start->copy()->addHour();
        }
        $participants = [];
        foreach ($service->participants as $participant) {
            $role = $participant->pivot->getAttribute('category');
            $participants[] = ['id' => $participant->id, 'role' => is_scalar($role) ? (string) $role : 'participant'];
        }
        $cityIds = $service->city !== null ? [$service->city->id] : [];
        foreach ($service->relatedCities as $city) {
            $cityIds[] = $city->id;
        }
        $locationIds = $service->location_id !== null ? [$service->location_id] : [];
        $title = isset($overrides['title']) && is_scalar($overrides['title'])
            ? (string) $overrides['title']
            : $service->titleTextWithParticipants();
        $description = isset($overrides['description']) && is_scalar($overrides['description'])
            ? (string) $overrides['description']
            : '';
        $location = isset($overrides['location']) && is_scalar($overrides['location'])
            ? (string) $overrides['location']
            : $this->text($service->getLocationTextAttribute());
        $categories = isset($overrides['categories']) && is_array($overrides['categories'])
            ? array_values(array_filter($overrides['categories'], 'is_string'))
            : ['Gottesdienst'];
        $metadata = [
            'hidden' => (bool) $service->hidden,
            'event_class' => $service->event_class,
        ];
        if (! $isException && $seriesUuid !== null && is_string($service->rrule) && trim($service->rrule) !== '') {
            $rule = preg_replace('/^RRULE:/i', '', trim($service->rrule)) ?? trim($service->rrule);
            if ($exportHorizon !== null
                && preg_match('/\b(COUNT|UNTIL)=/i', $rule) !== 1) {
                $horizon = $allDay
                    ? $exportHorizon->setTimezone('Europe/Berlin')->format('Ymd')
                    : $exportHorizon->format('Ymd\THis\Z');
                $rule .= ';UNTIL='.$horizon;
            }
            $metadata['rrule'] = $rule;
        }
        if ($exdates !== []) {
            $metadata['exdates'] = $exdates;
        }

        return CalendarEntryData::fromArray([
            'source_type' => $this->sourceType(),
            'source_id' => (string) $service->id,
            'source_key' => $sourceKey,
            'type' => 'service',
            'title' => $title,
            'description' => $description,
            'location' => $location,
            'starts_at' => $start,
            'ends_at' => $end,
            'all_day' => $allDay,
            'timezone' => 'Europe/Berlin',
            'status' => CalendarEntryStatus::CONFIRMED,
            'busy' => true,
            'visibility' => (bool) $service->hidden ? CalendarEntryVisibility::INTERNAL : CalendarEntryVisibility::PUBLIC,
            'categories' => $categories,
            'metadata' => $metadata,
            'participants' => $participants,
            'city_ids' => array_values(array_unique($cityIds)),
            'location_ids' => array_values(array_unique($locationIds)),
            'tag_ids' => $service->tags->pluck('id')->all(),
            'series_uuid' => $seriesUuid,
            'recurrence_id' => $recurrenceId,
            'is_exception' => $isException,
        ]);
    }

    /**
     * Liest eine positive Ganzzahl aus der Konfiguration mit sicherem Fallback.
     */
    private function configInt(string $key, int $default, int $minimum = 0): int
    {
        $value = config($key, $default);

        return is_numeric($value) ? max($minimum, (int) $value) : $default;
    }

    /**
     * Formatiert einen Zeitpunkt als lokale Serien-RECURRENCE-ID.
     */
    private function localRecurrenceId(?CarbonInterface $date): ?string
    {
        if (! $date instanceof CarbonInterface) {
            return null;
        }

        return CarbonImmutable::instance($date)->setTimezone('Europe/Berlin')->format('Ymd\THis');
    }
}
