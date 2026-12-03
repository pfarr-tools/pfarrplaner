<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace App\Support\Seating;

use App\Models\Service;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Serialisiert Sitzplatzbuchungen je Gottesdienst.
 *
 * Kapazitätsprüfung und Anlegen beziehungsweise Ändern einer Buchung müssen in
 * einer gemeinsamen Transaktion liegen. Die Sperre wird auf der Zeile des
 * Gottesdienstes geholt, bevor irgendeine Buchung dieses Gottesdienstes gelesen
 * wird. Damit sieht eine wartende Anfrage die Buchung der vorangegangenen
 * Anfrage und kann einen bereits vergebenen Platz nicht erneut vergeben.
 *
 * Auf SQLite wird `lockForUpdate()` von Laravel nicht in eine Sperre
 * übersetzt; dort trägt die Datenbank die Schreibserialisierung selbst. Die
 * Nebenläufigkeitsprüfung gegen MariaDB läuft deshalb als eigener Test.
 */
class BookingSeatAllocator
{
    /**
     * Führt eine Buchungsoperation unter einer exklusiven Sperre des Gottesdienstes aus.
     *
     * Die Sperre wird als erstes innerhalb der Transaktion geholt, damit die
     * Transaktion ihren Lesesnapshot nicht vor der Sperre aufbaut. Die
     * übergebene Operation erhält den gesperrten, neu geladenen Gottesdienst.
     * Bei einer Ausnahme wird die Transaktion zurückgerollt; bei einem
     * Deadlock versucht Laravel den Ablauf bis zu dreimal erneut.
     *
     * @template TResult
     *
     * @param  int|string  $serviceId  ID des Gottesdienstes, dessen Plätze vergeben werden.
     * @param  Closure(Service): TResult  $operation  Buchungsoperation unter der Sperre.
     * @return TResult Ergebnis der Operation.
     *
     * @param-immediately-invoked-callable $operation Die Operation läuft innerhalb dieser Transaktion vollständig durch.
     */
    public function forService(int|string $serviceId, Closure $operation): mixed
    {
        return $this->inTransaction(function () use ($serviceId, $operation): mixed {
            /** @var Service $lockedService Gesperrter Gottesdienst mit frischem Lesesnapshot. */
            $lockedService = Service::query()->whereKey((int) $serviceId)->lockForUpdate()->firstOrFail();

            return $operation($lockedService);
        });
    }

    /**
     * Führt den übergebenen Ablauf in einer Transaktion mit drei Wiederholungen aus.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback  Ablauf, der unter der Transaktion steht.
     * @return TResult Ergebnis des Ablaufs.
     *
     * @param-immediately-invoked-callable $callback Der Ablauf wird vor der Rückkehr dieser Methode ausgeführt.
     */
    private function inTransaction(Closure $callback): mixed
    {
        return DB::transaction($callback, 3);
    }
}
