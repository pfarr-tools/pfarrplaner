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

use App\Calendar\Contracts\SchoolHolidayProvider;
use App\Calendar\Data\RecurrenceOccurrence;
use App\Calendar\Data\RecurrenceResult;
use App\Models\Calendar\ServiceRecurrenceException;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Recurr\Exception\InvalidRRule;
use Recurr\Rule;
use Recurr\Transformer\ArrayTransformer;
use Recurr\Transformer\ArrayTransformerConfig;

/**
 * Expandiert fachliche Serien mit dauerhaften Ausnahmen und regelbasierten Ausschlüssen.
 */
class RecurrenceService
{
    /**
     * Injiziert den lokalen Ferien- und Feiertagsprovider.
     */
    public function __construct(private readonly SchoolHolidayProvider $holidays) {}

    /**
     * Expandiert eine Serie und wendet Ausnahmen sowie Ferien-/Feiertagsregeln an.
     */
    public function expand(
        Service $service,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        int $maxOccurrences = 5000,
    ): RecurrenceResult {
        $timing = $this->timing($service);
        if ($timing === null) {
            return new RecurrenceResult([]);
        }
        $allDay = $timing['allDay'];
        $duration = $timing['duration'];
        $starts = $this->ruleStarts($service, $timing, $to, $maxOccurrences);

        /** @var Collection<int, ServiceRecurrenceException> $exceptions */
        $exceptions = $service->recurrenceExceptions()->get();
        $byOriginal = [];
        $additions = [];
        foreach ($exceptions as $exception) {
            if ($exception->kind === ServiceRecurrenceException::KIND_ADD) {
                $additions[] = $exception;

                continue;
            }
            $key = CarbonImmutable::instance($exception->original_starts_at)->utc()->format('Y-m-d H:i:s');
            $byOriginal[$key] = $exception;
        }

        $warnings = [];
        $coverageComplete = true;
        $occurrences = [];
        $excludedRecurrenceIds = [];
        $fromUtc = $from !== null ? CarbonImmutable::instance($from)->utc() : null;
        $toUtc = $to !== null ? CarbonImmutable::instance($to)->utc() : null;
        foreach ($starts as $startLocal) {
            $endLocalOccurrence = $allDay ? $startLocal->addDay() : $startLocal->addMinutes(max(1, $duration));
            $originalStartUtc = $startLocal->utc();
            $originalEndUtc = $endLocalOccurrence->utc();
            $key = $originalStartUtc->format('Y-m-d H:i:s');
            $recurrenceId = $startLocal->format('Ymd\THis');
            $exception = $byOriginal[$key] ?? null;
            if ($exception !== null && $exception->kind === ServiceRecurrenceException::KIND_CANCEL) {
                $excludedRecurrenceIds[] = $recurrenceId;

                continue;
            }
            $occurrenceStart = $exception?->starts_at !== null
                ? CarbonImmutable::instance($exception->starts_at)->utc()
                : $originalStartUtc;
            $occurrenceEnd = $exception?->ends_at !== null
                ? CarbonImmutable::instance($exception->ends_at)->utc()
                : $originalEndUtc;
            $isExplicit = $exception !== null;
            if (! $this->inRange($occurrenceStart, $occurrenceEnd, $fromUtc, $toUtc)) {
                continue;
            }
            if (! $isExplicit) {
                $excluded = $this->isExcludedByRules($service, $startLocal, $allDay ? null : $endLocalOccurrence, $warnings, $coverageComplete);
                if ($excluded) {
                    $excludedRecurrenceIds[] = $recurrenceId;

                    continue;
                }
            }
            $occurrences[] = new RecurrenceOccurrence(
                recurrenceId: $recurrenceId,
                originalStartsAt: $originalStartUtc,
                originalEndsAt: $originalEndUtc,
                startsAt: $occurrenceStart,
                endsAt: $occurrenceEnd,
                allDay: $allDay,
                isException: $isExplicit,
                isExplicitAddition: false,
                overrides: $exception !== null ? ($exception->overrides ?? []) : [],
            );
        }

        foreach ($additions as $addition) {
            if ($addition->starts_at === null || $addition->ends_at === null) {
                continue;
            }
            $start = CarbonImmutable::instance($addition->starts_at)->utc();
            $end = CarbonImmutable::instance($addition->ends_at)->utc();
            if (! $this->inRange($start, $end, $fromUtc, $toUtc)) {
                continue;
            }
            $occurrences[] = new RecurrenceOccurrence(
                recurrenceId: 'add-'.$addition->id,
                originalStartsAt: CarbonImmutable::instance($addition->original_starts_at)->utc(),
                originalEndsAt: CarbonImmutable::instance($addition->original_ends_at ?? $addition->starts_at)->utc(),
                startsAt: $start,
                endsAt: $end,
                allDay: $allDay,
                isException: true,
                isExplicitAddition: true,
                overrides: $addition->overrides ?? [],
            );
        }

        usort($occurrences, static fn (RecurrenceOccurrence $a, RecurrenceOccurrence $b): int => $a->startsAt <=> $b->startsAt);

        return new RecurrenceResult(
            $occurrences,
            array_values(array_unique($warnings)),
            $coverageComplete,
            array_values(array_unique($excludedRecurrenceIds)),
        );
    }

    /**
     * Expandiert ausschließlich die reine Serienregel ohne Ausnahmen und Regelausschlüsse.
     *
     * Die Methode dient der Rekonstruktion historischer Vorkommen und wendet
     * weder dauerhafte `ServiceRecurrenceException`-Einträge noch Ferien- oder
     * Feiertagsregeln an. Zeitraumgrenzen filtern wie bei `expand()` auf die
     * tatsächlichen Vorkommenszeiten; unbefristete Regeln enden an der
     * übergebenen Obergrenze oder nach fünf Jahren ab dem aktuellen Zeitpunkt.
     */
    public function expandRule(
        Service $service,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        int $maxOccurrences = 5000,
    ): RecurrenceResult {
        $timing = $this->timing($service);
        if ($timing === null) {
            return new RecurrenceResult([]);
        }
        $starts = $this->ruleStarts($service, $timing, $to, $maxOccurrences);
        $fromUtc = $from !== null ? CarbonImmutable::instance($from)->utc() : null;
        $toUtc = $to !== null ? CarbonImmutable::instance($to)->utc() : null;
        $occurrences = [];
        foreach ($starts as $startLocal) {
            $endLocalOccurrence = $timing['allDay']
                ? $startLocal->addDay()
                : $startLocal->addMinutes(max(1, $timing['duration']));
            $originalStartUtc = $startLocal->utc();
            $originalEndUtc = $endLocalOccurrence->utc();
            if (! $this->inRange($originalStartUtc, $originalEndUtc, $fromUtc, $toUtc)) {
                continue;
            }
            $occurrences[] = new RecurrenceOccurrence(
                recurrenceId: $startLocal->format('Ymd\THis'),
                originalStartsAt: $originalStartUtc,
                originalEndsAt: $originalEndUtc,
                startsAt: $originalStartUtc,
                endsAt: $originalEndUtc,
                allDay: $timing['allDay'],
            );
        }

        return new RecurrenceResult($occurrences);
    }

    /**
     * Ermittelt Start, Dauer und Ende der ersten lokalen Vorkommenszeit.
     *
     * @return array{localStart: CarbonImmutable, allDay: bool, duration: int, endLocal: CarbonImmutable}|null
     */
    private function timing(Service $service): ?array
    {
        $serviceDate = $service->date;
        if ($serviceDate === null) {
            return null;
        }
        $allDay = (bool) ($service->is_allday ?? false);
        $duration = (int) ($service->duration ?? 60);
        $localStart = CarbonImmutable::instance($serviceDate)->setTimezone('Europe/Berlin');
        if ($allDay) {
            $localStart = $localStart->startOfDay();
        }
        $endLocal = $allDay ? $localStart->addDay() : $localStart->addMinutes(max(1, $duration));

        return [
            'localStart' => $localStart,
            'allDay' => $allDay,
            'duration' => $duration,
            'endLocal' => $endLocal,
        ];
    }

    /**
     * Expandiert die lokalen Startzeitpunkte der reinen RRULE.
     *
     * @param  array{localStart: CarbonImmutable, allDay: bool, duration: int, endLocal: CarbonImmutable}  $timing  Zeitparameter der Serie.
     * @return list<CarbonImmutable> Lokale Startzeitpunkte in Europe/Berlin.
     */
    private function ruleStarts(
        Service $service,
        array $timing,
        ?CarbonInterface $to,
        int $maxOccurrences,
    ): array {
        $timezone = 'Europe/Berlin';
        $localStart = $timing['localStart'];
        $starts = [];
        $ruleString = is_string($service->rrule) ? trim($service->rrule) : '';
        if ($ruleString === '') {
            $starts[] = $localStart;

            return $starts;
        }
        try {
            $rule = new Rule($ruleString);
            $rule->setTimezone($timezone);
            $rule->setStartDate($localStart->toDateTime());
            $rule->setEndDate($timing['endLocal']->toDateTime());
            if (($rule->getCount() === null || $rule->getCount() === 0) && $rule->getUntil() === null) {
                $horizon = $to !== null
                    ? CarbonImmutable::instance($to)->setTimezone($timezone)
                    : CarbonImmutable::instance(now())->setTimezone($timezone)->addYears(5);
                $rule->setUntil($horizon->toDateTime());
            }
            $transformer = new ArrayTransformer((new ArrayTransformerConfig)->setVirtualLimit($maxOccurrences + 1));
            foreach ($transformer->transform($rule) as $recurrence) {
                if (count($starts) >= $maxOccurrences) {
                    break;
                }
                $starts[] = CarbonImmutable::instance($recurrence->getStart())->setTimezone($timezone);
            }
        } catch (InvalidRRule) {
            $starts[] = $localStart;
        }

        return $starts;
    }

    /**
     * Prüft, ob ein Vorkommen mit den UTC-Grenzen überlappt.
     */
    private function inRange(
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        ?CarbonImmutable $fromUtc,
        ?CarbonImmutable $toUtc,
    ): bool {
        return ! ($fromUtc !== null && $endUtc <= $fromUtc)
            && ! ($toUtc !== null && $startUtc >= $toUtc);
    }

    /**
     * Ermittelt das Bundesland aus dem Dienst oder der globalen Kalenderkonfiguration.
     */
    private function holidayState(Service $service): string
    {
        if (is_string($service->school_holiday_state) && $service->school_holiday_state !== '') {
            return $service->school_holiday_state;
        }
        $configured = config('calendar.vacation_state', 'BW');

        return is_scalar($configured) ? (string) $configured : 'BW';
    }

    /**
     * Prüft Regelausschlüsse für Ferien und gesetzliche Feiertage.
     *
     * @param  list<string>  $warnings  Gesammelte Abdeckungswarnungen.
     */
    private function isExcludedByRules(
        Service $service,
        CarbonImmutable $startLocal,
        ?CarbonImmutable $endLocal,
        array &$warnings,
        bool &$coverageComplete,
    ): bool {
        $days = [$startLocal->startOfDay()];
        if ($endLocal !== null) {
            $cursor = $startLocal->startOfDay();
            $lastDay = $endLocal->copy()->subSecond()->startOfDay();
            while ($cursor < $lastDay) {
                $cursor = $cursor->addDay();
                $days[] = $cursor;
            }
        }

        if ((bool) ($service->exclude_school_holidays ?? false)) {
            $state = $this->holidayState($service);
            foreach ($days as $day) {
                $year = $day->year;
                if (! $this->holidays->hasCoverage($state, $year)) {
                    $warnings[] = 'Keine vollständige Ferienabdeckung für '.$state.' '.$year.'.';
                    $coverageComplete = false;

                    continue;
                }
                if ($this->holidays->isSchoolHoliday($day, $state)) {
                    return true;
                }
            }
        }

        if ((bool) ($service->exclude_public_holidays ?? false)) {
            $state = $this->holidayState($service);
            foreach ($days as $day) {
                $year = $day->year;
                if (! $this->holidays->hasPublicHolidayCoverage($state, $year)) {
                    $warnings[] = 'Keine vollständige Feiertagsabdeckung für '.$state.' '.$year.'.';
                    $coverageComplete = false;

                    continue;
                }
                if ($this->holidays->isPublicHoliday($day, $state)) {
                    return true;
                }
            }
        }

        return false;
    }
}
