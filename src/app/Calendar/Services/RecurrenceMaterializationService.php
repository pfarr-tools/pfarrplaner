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

use App\Models\Calendar\Occurence;
use App\Models\Service;
use Carbon\CarbonImmutable;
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
     * RecurrenceService angewendet. Ein Aufruf innerhalb desselben Horizonts
     * erzeugt deshalb keine fachlich abweichenden Vorkommen.
     */
    public function sync(Service $service): int
    {
        return (int) $this->transaction(function () use ($service): int {
            Occurence::query()->where('service_id', $service->id)->delete();
            if ($service->date === null) {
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
            $count = 0;
            foreach ($result->occurrences as $occurrence) {
                Occurence::query()->create([
                    'service_id' => $service->id,
                    'start' => $occurrence->startsAt->utc(),
                    'end' => $occurrence->endsAt->utc(),
                ]);
                $count++;
            }

            return $count;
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
