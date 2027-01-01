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
use App\Models\Calendar\Occurence;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/**
 * Materialisiert Serienvorkommen idempotent innerhalb eines rollierenden Horizonts.
 */
class RecurrenceMaterializationService
{
    /**
     * Erzeugt den Dienst mit der zentralen Serienexpansion.
     */
    public function __construct(private readonly RecurrenceService $recurrences) {}

    /**
     * Gleicht die gespeicherten Vorkommen eines Gottesdienstes mit der Serie ab.
     *
     * Dauerhafte Ausnahmen und Ferien-/Feiertagsregeln werden über
     * RecurrenceService angewendet. Bestehende Vorkommen werden anhand ihrer
     * stabilen Recurrence-ID wiederverwendet, sodass unveränderte Geschwister
     * ihre IDs behalten; nur tatsächlich entfallene Vorkommen werden gelöscht.
     */
    public function sync(Service $service): int
    {
        return (int) $this->transaction(function () use ($service): int {
            $serviceId = $service->getKey();
            if (! is_int($serviceId) && ! is_string($serviceId)) {
                return 0;
            }
            /** @var EloquentCollection<int, Occurence> $existing */
            $existing = Occurence::query()->where('service_id', $serviceId)->get();
            if ($service->date === null) {
                foreach ($existing as $row) {
                    $row->delete();
                }

                return 0;
            }
            $rule = is_string($service->rrule) ? trim($service->rrule) : '';
            $from = null;
            $to = null;
            $max = 5000;
            if ($rule !== '') {
                $from = CarbonImmutable::now('Europe/Berlin')
                    ->subMonths($this->configInt('calendar.recurrence_past_months', 24, 0))
                    ->startOfDay();
                $to = CarbonImmutable::now('Europe/Berlin')
                    ->addMonths($this->configInt('calendar.recurrence_horizon_months', 60, 1))
                    ->endOfDay();
                $max = $this->configInt('calendar.recurrence_max_occurrences', 5000, 1);
            }
            $result = $this->recurrences->expand($service, $from, $to, $max);
            $byKey = [];
            $unkeyed = [];
            foreach ($existing as $row) {
                $key = $row->getAttribute('recurrence_key');
                if (is_string($key) && $key !== '') {
                    $byKey[$key] = $row;
                } else {
                    $unkeyed[] = $row;
                }
            }
            $matchedIds = [];
            $count = 0;
            foreach ($result->occurrences as $occurrence) {
                $row = $this->findExistingRow($occurrence, $byKey, $unkeyed);
                $row = $this->storeOccurrence($serviceId, $row, $occurrence);
                $rowId = $row->getKey();
                if (is_int($rowId) || is_string($rowId)) {
                    $matchedIds[(string) $rowId] = true;
                }
                $count++;
            }
            foreach ($existing as $row) {
                $rowId = $row->getKey();
                if ((is_int($rowId) || is_string($rowId)) && isset($matchedIds[(string) $rowId])) {
                    continue;
                }
                if ($from !== null && $to !== null
                    && ! $this->overlapsWindow($row, $from, $to)) {
                    continue;
                }
                $row->delete();
            }

            return $count;
        });
    }

    /**
     * Stellt ein einzelnes Vorkommen idempotent materialisiert bereit.
     *
     * Wird für Ausgaben benötigt, die außerhalb des rollierenden
     * Materialisierungshorizonts liegen und dennoch eine stabile
     * Vorkommens-ID benötigen.
     */
    public function ensureOccurrence(Service $service, RecurrenceOccurrence $occurrence): Occurence
    {
        return $this->transaction(function () use ($service, $occurrence): Occurence {
            $serviceId = $service->getKey();
            if (! is_int($serviceId) && ! is_string($serviceId)) {
                throw new \InvalidArgumentException('Gottesdienst ohne gültige Kennung.');
            }
            $key = $occurrence->recurrenceId;
            /** @var Occurence|null $row */
            $row = Occurence::query()
                ->where('service_id', $serviceId)
                ->where('recurrence_key', $key)
                ->first();
            if (! $row instanceof Occurence) {
                $startUtc = $occurrence->startsAt->utc();
                $endUtc = $occurrence->endsAt->utc();
                foreach (Occurence::query()
                    ->where('service_id', $serviceId)
                    ->whereNull('recurrence_key')
                    ->get() as $candidate) {
                    if ($this->sameInterval($candidate, $startUtc, $endUtc)) {
                        $row = $candidate;
                        break;
                    }
                }
            }

            return $this->storeOccurrence($serviceId, $row, $occurrence);
        });
    }

    /**
     * Erneuert die Vorkommen aller Serien für den fortlaufenden Horizont.
     */
    public function syncAll(): int
    {
        $synced = 0;
        Service::query()
            ->whereNotNull('rrule')
            ->where('rrule', '!=', '')
            ->orderBy('id')
            ->chunkById(100, function (EloquentCollection $services) use (&$synced): void {
                foreach ($services as $service) {
                    $this->sync($service);
                    $synced++;
                }
            });

        return $synced;
    }

    /**
     * Findet ein bestehendes Vorkommen anhand stabiler Kennung oder Zeitintervall.
     *
     * @param  array<string, Occurence>  $byKey  Bereits zugeordnete Vorkommen.
     * @param  array<int, Occurence>  $unkeyed  Noch nicht zugeordnete Altvorkommen.
     */
    private function findExistingRow(RecurrenceOccurrence $occurrence, array &$byKey, array &$unkeyed): ?Occurence
    {
        $key = $occurrence->recurrenceId;
        if (isset($byKey[$key])) {
            $row = $byKey[$key];
            unset($byKey[$key]);

            return $row;
        }
        $startUtc = $occurrence->startsAt->utc();
        $endUtc = $occurrence->endsAt->utc();
        foreach ($unkeyed as $index => $candidate) {
            if ($this->sameInterval($candidate, $startUtc, $endUtc)) {
                unset($unkeyed[$index]);

                return $candidate;
            }
        }

        return null;
    }

    /**
     * Legt ein fehlendes Vorkommen an oder aktualisiert ein bestehendes.
     *
     * @param  int|string  $serviceId  Gottesdienst-Kennung.
     */
    private function storeOccurrence(
        int|string $serviceId,
        ?Occurence $row,
        RecurrenceOccurrence $occurrence,
    ): Occurence {
        $attributes = [
            'recurrence_key' => $occurrence->recurrenceId,
            'start' => $occurrence->startsAt->utc(),
            'end' => $occurrence->endsAt->utc(),
        ];
        if ($row instanceof Occurence) {
            $row->fill($attributes);
            if ($row->isDirty()) {
                $row->save();
            }

            return $row;
        }

        /** @var Occurence $created */
        $created = Occurence::query()->create($attributes + ['service_id' => $serviceId]);

        return $created;
    }

    /**
     * Prüft, ob ein materialisiertes Vorkommen das Zeitintervall exakt abbildet.
     */
    private function sameInterval(Occurence $row, CarbonImmutable $startUtc, CarbonImmutable $endUtc): bool
    {
        $rowStart = $row->getAttribute('start');
        $rowEnd = $row->getAttribute('end');

        return $rowStart instanceof CarbonInterface
            && $rowEnd instanceof CarbonInterface
            && $rowStart->utc()->equalTo($startUtc)
            && $rowEnd->utc()->equalTo($endUtc);
    }

    /**
     * Prüft, ob ein materialisiertes Vorkommen mit dem Abgleichfenster überlappt.
     */
    private function overlapsWindow(Occurence $row, CarbonInterface $from, CarbonInterface $to): bool
    {
        $rowStart = $row->getAttribute('start');
        $rowEnd = $row->getAttribute('end');
        if (! $rowStart instanceof CarbonInterface || ! $rowEnd instanceof CarbonInterface) {
            return true;
        }

        return $rowStart->lt($to) && $rowEnd->gt($from);
    }

    /**
     * Liest eine Ganzzahl aus der Konfiguration mit sicherem Fallback.
     */
    private function configInt(string $key, int $default, int $minimum): int
    {
        $value = config($key, $default);

        return is_numeric($value) ? max($minimum, (int) $value) : $default;
    }

    /**
     * Führt einen Transaktionsrumpf aus und reicht geprüfte Fachausnahmen weiter.
     *
     * @param  Closure(): T  $callback  Transaktionsrumpf.
     * @return T Rückgabewert des Callbacks.
     *
     * @template T
     *
     * @param-immediately-invoked-callable $callback
     */
    private function transaction(Closure $callback): mixed
    {
        return DB::transaction($callback);
    }
}
