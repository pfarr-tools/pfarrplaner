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

use App\Calendar\Data\RecurrenceOccurrence;
use App\Models\Calendar\ServiceRecurrenceException;
use App\Models\Scopes\ServicesOnlyScope;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Rekonstruiert manuelle Einzelausschlüsse aus dem Bestand vor der Serienmigration.
 *
 * Vor der Einführung dauerhafter Serienausnahmen löschten Web- und API-Pfade
 * einzelne `occurences`-Zeilen unmittelbar. Der Dienst erkennt fehlende
 * Vorkommen innerhalb der nachweisbaren historischen Materialisierung und
 * überführt sie idempotent in `service_recurrence_exceptions` mit Art `cancel`.
 * Nicht eindeutig rekonstruierbare Lücken bleiben unangetastet und werden im
 * Rückgabewert als deferred beziehungsweise skipped_services ausgewiesen.
 */
class LegacyRecurrenceExceptionBackfillService
{
    public const NOTE = 'Rekonstruiert aus manuellem Vorkommensausschluss vor der Serienmigration.';

    private const LEGACY_MAX_OCCURRENCES = 5000;

    private const LEGACY_HORIZON_YEARS = 5;

    /**
     * Injiziert die reine Serienexpansion für die Rekonstruktion.
     */
    public function __construct(private readonly RecurrenceService $recurrences) {}

    /**
     * Führt die Rekonstruktion über alle nicht gelöschten Gottesdienste aus.
     *
     * @return array{created:int, planned:int, existing:int, deferred:int, skipped_services:int} Zusammenfassung der angelegten, geplanten, bereits vorhandenen, zurückgestellten und übersprungenen Fälle.
     */
    public function backfill(bool $dryRun = false): array
    {
        $summary = [
            'created' => 0,
            'planned' => 0,
            'existing' => 0,
            'deferred' => 0,
            'skipped_services' => 0,
        ];
        Service::query()
            ->withoutGlobalScope(ServicesOnlyScope::class)
            ->setEagerLoads([])
            ->whereNotNull('date')
            ->orderBy('id')
            ->chunkById(100, function (EloquentCollection $services) use (&$summary, $dryRun): void {
                foreach ($services as $service) {
                    $this->backfillService($service, $dryRun, $summary);
                }
            });

        return $summary;
    }

    /**
     * Rekonstruiert Ausnahmen für einen einzelnen Gottesdienst transaktional.
     *
     * @param  array{created:int, planned:int, existing:int, deferred:int, skipped_services:int}  $summary  Laufende Zusammenfassung.
     */
    private function backfillService(Service $service, bool $dryRun, array &$summary): void
    {
        $serviceId = $service->getKey();
        if (! is_int($serviceId) && ! is_string($serviceId)) {
            $summary['skipped_services']++;

            return;
        }
        $this->transaction(function () use ($service, $serviceId, $dryRun, &$summary): void {
            DB::table('services')
                ->where('id', $serviceId)
                ->lockForUpdate()
                ->first(['id']);
            if ((bool) ($service->exclude_school_holidays ?? false)
                || (bool) ($service->exclude_public_holidays ?? false)) {
                $summary['skipped_services']++;

                return;
            }
            $rowObjects = DB::table('occurences')
                ->where('service_id', $serviceId)
                ->orderBy('id')
                ->get(['id', 'start', 'end', 'recurrence_key'])
                ->all();
            $exceptionRows = DB::table('service_recurrence_exceptions')
                ->where('service_id', $serviceId)
                ->orderBy('id')
                ->get(['original_starts_at', 'kind'])
                ->all();
            $handledOriginals = [];
            foreach ($exceptionRows as $exceptionRow) {
                if (! is_object($exceptionRow)) {
                    continue;
                }
                $parsed = $this->parseTimestamp($exceptionRow->original_starts_at ?? null);
                if ($parsed !== null) {
                    $handledOriginals[$parsed->format('Y-m-d H:i:s')] = true;
                }
            }
            $rowKeys = [];
            $legacyStarts = [];
            $legacyLocalDates = [];
            $invalidRows = false;
            foreach ($rowObjects as $row) {
                if (! is_object($row)) {
                    $invalidRows = true;

                    continue;
                }
                $key = isset($row->recurrence_key) && is_string($row->recurrence_key)
                    ? trim($row->recurrence_key)
                    : '';
                if (str_starts_with($key, 'add-')) {
                    continue;
                }
                if ($key !== '' && ! str_starts_with($key, 'legacy-')) {
                    $rowKeys[$key] = true;

                    continue;
                }
                $start = $this->parseTimestamp($row->start ?? null);
                if ($start === null) {
                    $invalidRows = true;

                    continue;
                }
                $legacyStarts[$start->format('Y-m-d H:i:s')] = true;
                $legacyLocalDates[$start->setTimezone('Europe/Berlin')->toDateString()] = true;
            }
            if ($invalidRows) {
                $summary['skipped_services']++;

                return;
            }
            $expected = $this->expectedOccurrences($service);
            if ($expected === []) {
                $summary['skipped_services']++;

                return;
            }
            $allDay = (bool) ($service->is_allday ?? false);
            $present = [];
            foreach ($expected as $index => $occurrence) {
                $key = $occurrence->originalStartsAt->utc()->format('Y-m-d H:i:s');
                $isPresent = isset($rowKeys[$occurrence->recurrenceId])
                    || isset($legacyStarts[$key]);
                if (! $isPresent && $allDay) {
                    $localDate = $occurrence->originalStartsAt->setTimezone('Europe/Berlin')->toDateString();
                    $isPresent = isset($legacyLocalDates[$localDate]);
                }
                $present[$index] = $isPresent;
            }
            if (count($expected) === 1) {
                $this->backfillSingle($expected[0], $present[0] ?? false, $rowObjects !== [], $handledOriginals, $serviceId, $dryRun, $summary);

                return;
            }
            if ($rowObjects === []) {
                $summary['skipped_services']++;

                return;
            }
            $presentIndices = [];
            foreach ($present as $index => $isPresent) {
                if ($isPresent) {
                    $presentIndices[] = $index;
                }
            }
            if (count($presentIndices) < 2) {
                $summary['skipped_services']++;

                return;
            }
            $firstPresent = min($presentIndices);
            $lastPresent = max($presentIndices);
            $rollingFrom = CarbonImmutable::now('Europe/Berlin')
                ->subMonths($this->configInt('calendar.recurrence_past_months', 24, 0))
                ->startOfDay()
                ->utc();
            $rollingTo = CarbonImmutable::now('Europe/Berlin')
                ->addMonths($this->configInt('calendar.recurrence_horizon_months', 60, 1))
                ->endOfDay()
                ->utc();
            $canInferLeading = $expected[0]->originalStartsAt->gte($rollingFrom)
                || $expected[$firstPresent]->originalStartsAt->lt($rollingFrom);
            $maxTrailingIndex = -1;
            foreach ($expected as $index => $occurrence) {
                if ($occurrence->originalStartsAt->lt($rollingTo)) {
                    $maxTrailingIndex = $index;
                }
            }
            foreach ($expected as $index => $occurrence) {
                if ($present[$index]) {
                    continue;
                }
                $key = $occurrence->originalStartsAt->utc()->format('Y-m-d H:i:s');
                $handled = isset($handledOriginals[$key]);
                $candidate = $index > $firstPresent && $index < $lastPresent;
                if ($index < $firstPresent) {
                    $candidate = $canInferLeading;
                } elseif ($index > $lastPresent) {
                    $candidate = $index <= $maxTrailingIndex;
                }
                if (! $candidate) {
                    if (! $handled) {
                        $summary['deferred']++;
                    } else {
                        $summary['existing']++;
                    }

                    continue;
                }
                if ($handled) {
                    $summary['existing']++;

                    continue;
                }
                $this->planOrCreateCancel($serviceId, $occurrence, $dryRun, $summary);
            }
        });
    }

    /**
     * Behandelt einzelne beziehungsweise nur einmal erwartete Vorkommen.
     *
     * @param  array<string, bool>  $handledOriginals  Bereits durch Ausnahmen abgedeckte Ursprungszeiten.
     * @param  array{created:int, planned:int, existing:int, deferred:int, skipped_services:int}  $summary  Laufende Zusammenfassung.
     */
    private function backfillSingle(
        RecurrenceOccurrence $expected,
        bool $present,
        bool $hasRows,
        array $handledOriginals,
        int|string $serviceId,
        bool $dryRun,
        array &$summary,
    ): void {
        if ($present) {
            return;
        }
        if ($hasRows) {
            $summary['skipped_services']++;

            return;
        }
        $key = $expected->originalStartsAt->utc()->format('Y-m-d H:i:s');
        if (isset($handledOriginals[$key])) {
            $summary['existing']++;

            return;
        }
        $this->planOrCreateCancel($serviceId, $expected, $dryRun, $summary);
    }

    /**
     * Plant oder speichert eine rekonstruierte dauerhafte Absage.
     *
     * @param  array{created:int, planned:int, existing:int, deferred:int, skipped_services:int}  $summary  Laufende Zusammenfassung.
     */
    private function planOrCreateCancel(
        int|string $serviceId,
        RecurrenceOccurrence $occurrence,
        bool $dryRun,
        array &$summary,
    ): void {
        $summary['planned']++;
        if ($dryRun) {
            return;
        }
        $now = now()->utc()->format('Y-m-d H:i:s');
        $inserted = DB::table('service_recurrence_exceptions')->insertOrIgnore([
            'service_id' => $serviceId,
            'original_starts_at' => $occurrence->originalStartsAt->utc()->format('Y-m-d H:i:s'),
            'original_ends_at' => $occurrence->originalEndsAt->utc()->format('Y-m-d H:i:s'),
            'kind' => ServiceRecurrenceException::KIND_CANCEL,
            'starts_at' => null,
            'ends_at' => null,
            'overrides' => null,
            'note' => self::NOTE,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        if ($inserted > 0) {
            $summary['created']++;
        } else {
            $summary['existing']++;
        }
    }

    /**
     * Ermittelt die historisch erwarteten Vorkommen der reinen Serie.
     *
     * @return list<RecurrenceOccurrence> Erwartete Vorkommen ohne Ausnahmen und Regelausschlüsse.
     */
    private function expectedOccurrences(Service $service): array
    {
        $ruleString = is_string($service->rrule) ? trim($service->rrule) : '';
        $to = null;
        if ($ruleString !== '' && preg_match('/\b(?:COUNT|UNTIL)=/i', $ruleString) !== 1) {
            $updatedAt = $service->updated_at;
            $year = $updatedAt instanceof CarbonInterface
                ? (int) $updatedAt->setTimezone('UTC')->format('Y')
                : (int) now()->utc()->format('Y');
            $to = CarbonImmutable::parse(sprintf('%04d-01-01 00:00:00', $year), 'UTC')
                ->addYears(self::LEGACY_HORIZON_YEARS);
        }

        return $this->recurrences
            ->expandRule($service, null, $to, self::LEGACY_MAX_OCCURRENCES)
            ->occurrences;
    }

    /**
     * Wandelt einen gespeicherten UTC-Zeitstempel in eine UTC-Instanz um.
     */
    private function parseTimestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse(trim($value), 'UTC')->utc();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Führt einen Transaktionsrumpf aus und reicht geprüfte Fachausnahmen weiter.
     *
     * @param  Closure(): void  $callback  Transaktionsrumpf.
     *
     * @param-immediately-invoked-callable $callback
     */
    private function transaction(Closure $callback): void
    {
        DB::transaction($callback);
    }

    /**
     * Liest eine Ganzzahl aus der Konfiguration mit sicherem Fallback.
     */
    private function configInt(string $key, int $default, int $minimum): int
    {
        $value = config($key, $default);

        return is_numeric($value) ? max($minimum, (int) $value) : $default;
    }
}
