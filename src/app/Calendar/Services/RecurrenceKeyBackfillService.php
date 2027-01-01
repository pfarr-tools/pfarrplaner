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

use App\Models\Scopes\ServicesOnlyScope;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Füllt die stabile Serienkennung bestehender materialisierter Vorkommen nach.
 *
 * Der Abgleich ist deterministisch: vorhandene Kennungen bleiben erhalten,
 * verschiebende oder zusätzliche Ausnahmen werden über ihre Zielzeiten
 * zugeordnet, alle übrigen Vorkommen über die aktuelle Serienexpansion
 * erkannt. Nicht rekonstruierbare oder kollidierende Altzeilen erhalten die
 * eindeutige Ersatzkennung `legacy-<id>`; ihre Datensatz-IDs bleiben erhalten.
 */
class RecurrenceKeyBackfillService
{
    /**
     * Ergänzt fehlende oder kollidierende recurrence_key-Werte aller Altzeilen.
     *
     * @return int Anzahl aktualisierter Vorkommenszeilen.
     */
    public function backfill(): int
    {
        $updated = 0;
        $serviceIds = DB::table('occurences')
            ->select('service_id')
            ->distinct()
            ->pluck('service_id')
            ->all();
        foreach ($serviceIds as $serviceId) {
            if (! is_int($serviceId) && ! is_string($serviceId)) {
                continue;
            }
            $updated += $this->backfillService($serviceId);
        }

        return $updated;
    }

    /**
     * Füllt die Kennungen aller Vorkommen eines Gottesdienstes auf.
     */
    private function backfillService(int|string $serviceId): int
    {
        $rows = DB::table('occurences')
            ->where('service_id', $serviceId)
            ->orderBy('id')
            ->get(['id', 'start', 'end', 'recurrence_key'])
            ->all();
        if ($rows === []) {
            return 0;
        }
        $used = [];
        $assignments = [];
        foreach ($rows as $row) {
            $rowId = is_object($row) && isset($row->id) && (is_int($row->id) || is_string($row->id))
                ? $row->id
                : null;
            if ($rowId === null) {
                continue;
            }
            $existing = is_object($row) ? $this->normalizeKey($row->recurrence_key ?? null) : null;
            if ($existing !== null && ! isset($used[$existing])) {
                $assignments[(string) $rowId] = $existing;
                $used[$existing] = true;
            }
        }
        $candidates = $this->candidateKeys($serviceId, $rows);
        foreach ($rows as $row) {
            if (! is_object($row) || ! isset($row->id) || (! is_int($row->id) && ! is_string($row->id))) {
                continue;
            }
            $rowKey = (string) $row->id;
            if (isset($assignments[$rowKey])) {
                continue;
            }
            $candidate = $candidates[$rowKey] ?? null;
            if ($candidate !== null && $candidate !== '' && ! isset($used[$candidate])) {
                $assignments[$rowKey] = $candidate;
                $used[$candidate] = true;

                continue;
            }
            $fallback = 'legacy-'.$rowKey;
            $suffix = 2;
            while (isset($used[$fallback])) {
                $fallback = 'legacy-'.$rowKey.'-'.$suffix;
                $suffix++;
            }
            $assignments[$rowKey] = $fallback;
            $used[$fallback] = true;
        }
        $updated = 0;
        foreach ($rows as $row) {
            if (! is_object($row) || ! isset($row->id) || (! is_int($row->id) && ! is_string($row->id))) {
                continue;
            }
            $rowKey = (string) $row->id;
            $assigned = $assignments[$rowKey] ?? 'legacy-'.$rowKey;
            $existing = $this->normalizeKey($row->recurrence_key ?? null);
            if ($existing === $assigned) {
                continue;
            }
            DB::table('occurences')
                ->where('id', $row->id)
                ->update(['recurrence_key' => $assigned]);
            $updated++;
        }

        return $updated;
    }

    /**
     * Ermittelt erwartete Recurrence-IDs für die vorhandenen Altzeilen.
     *
     * @param  array<int, object>  $rows  Bestehende Vorkommenszeilen.
     * @return array<string, string> Zuordnung Zeilen-ID zu stabiler Kennung.
     */
    private function candidateKeys(int|string $serviceId, array $rows): array
    {
        try {
            $service = Service::withTrashed()
                ->withoutGlobalScope(ServicesOnlyScope::class)
                ->setEagerLoads([])
                ->find($serviceId);
        } catch (Throwable) {
            return [];
        }
        if (! $service instanceof Service || $service->date === null) {
            return [];
        }
        $starts = [];
        $ends = [];
        foreach ($rows as $row) {
            if (! is_object($row)) {
                continue;
            }
            $start = $this->parseTimestamp($row->start ?? null);
            $end = $this->parseTimestamp($row->end ?? null);
            if ($start !== null) {
                $starts[] = $start;
            }
            if ($end !== null) {
                $ends[] = $end;
            }
        }
        if ($starts === []) {
            return [];
        }
        $from = min($starts)->subDay();
        $maxEnd = $ends !== [] ? max($ends)->addDay() : max($starts)->addDay();
        $to = $maxEnd->greaterThan($from) ? $maxEnd : $from->addDays(2);
        $configured = config('calendar.recurrence_max_occurrences', 5000);
        $maxOccurrences = max(is_numeric($configured) ? (int) $configured : 5000, count($rows) * 4 + 100, 500);
        try {
            $result = app(RecurrenceService::class)->expand($service, $from, $to, $maxOccurrences);
        } catch (Throwable) {
            return [];
        }
        $byInterval = [];
        $byStart = [];
        foreach ($result->occurrences as $occurrence) {
            $startKey = $occurrence->startsAt->utc()->format('Y-m-d H:i:s');
            $endKey = $occurrence->endsAt->utc()->format('Y-m-d H:i:s');
            $byInterval[$startKey.'|'.$endKey] = $occurrence->recurrenceId;
            $byStart[$startKey] ??= $occurrence->recurrenceId;
        }
        $candidates = [];
        foreach ($rows as $row) {
            if (! is_object($row) || ! isset($row->id) || (! is_int($row->id) && ! is_string($row->id))) {
                continue;
            }
            $start = $this->parseTimestamp($row->start ?? null);
            if ($start === null) {
                continue;
            }
            $startKey = $start->format('Y-m-d H:i:s');
            $end = $this->parseTimestamp($row->end ?? null);
            $intervalKey = $startKey.'|'.($end?->format('Y-m-d H:i:s') ?? '');
            $candidate = $byInterval[$intervalKey] ?? $byStart[$startKey] ?? null;
            if ($candidate !== null) {
                $candidates[(string) $row->id] = $candidate;
            }
        }

        return $candidates;
    }

    /**
     * Normalisiert eine vorhandene Kennung oder verwirft ungültige Werte.
     */
    private function normalizeKey(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '' || strlen($trimmed) > 64) {
            return null;
        }

        return $trimmed;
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
}
