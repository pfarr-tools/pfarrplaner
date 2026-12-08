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

use App\Models\Leave\Absence;
use App\Models\Leave\FuneralAvailability;
use App\Models\Leave\Poolmaster;
use App\Models\People\User;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Berechnet kalendertaggenaue Zeiträume für Beerdigungsverfügbarkeiten.
 *
 * Sämtliche Eingaben werden als Berliner Kalendertag behandelt. Die
 * Berechnung zählt Kalendertage und bleibt dadurch von Zeitumstellungen
 * unabhängig.
 */
class FuneralAvailabilityService
{
    /**
     * Liefert die auswählbaren Tage der 14 Kalendertage nach einem Enddatum.
     *
     * Sonntage gehören zum Zeitraum, werden aber nicht als Auswahl ausgegeben.
     * Samstage bleiben auswählbar.
     *
     * @param  CarbonInterface  $endDate  Letzter Tag des Ausgangszeitraums.
     * @return list<string> ISO-Datumswerte der auswählbaren Tage.
     */
    public function selectableDatesAfter(CarbonInterface $endDate): array
    {
        $end = CarbonImmutable::instance($endDate)->setTimezone('Europe/Berlin')->startOfDay();
        $dates = [];

        for ($offset = 1; $offset <= 14; $offset++) {
            $date = $end->addDays($offset);
            if ($date->isSunday()) {
                continue;
            }

            $dates[] = $date->toDateString();
        }

        return $dates;
    }

    /**
     * Liefert die gespeicherten Werte für die auswählbaren Tage einer Abwesenheit.
     *
     * Nicht gespeicherte Tage werden als vollständig verfügbar behandelt.
     *
     * @param  Absence  $absence  Bezugsabwesenheit.
     * @return list<array{date: string, morning: bool, local_standard: bool, afternoon: bool}> Tageswerte.
     */
    public function configurationForAbsence(Absence $absence): array
    {
        /** @var Collection<string, FuneralAvailability> $stored */
        $stored = $absence->funeralAvailabilities()->get()->keyBy(
            static fn (FuneralAvailability $availability): string => $availability->date
        );

        return array_map(static function (string $date) use ($stored): array {
            $availability = $stored->get($date);
            if (! $availability instanceof FuneralAvailability) {
                return ['date' => $date, 'morning' => true, 'local_standard' => true, 'afternoon' => true];
            }

            return [
                'date' => $date,
                'morning' => $availability->morning_available,
                'local_standard' => $availability->local_standard_available,
                'afternoon' => $availability->afternoon_available,
            ];
        }, $this->selectableDatesAfter($absence->to));
    }

    /**
     * Speichert die manuelle Konfiguration und erhält Angaben gleicher Kalendertage.
     *
     * Werte außerhalb des gültigen Zeitraums oder Sonntage werden abgelehnt.
     * Fehlende neue Tage erhalten die Standardverfügbarkeit; Tage außerhalb des
     * neu berechneten Zeitraums werden entfernt.
     *
     * @param  Absence  $absence  Bezugsabwesenheit.
     * @param  array<int, array<string, mixed>>  $configuration  Übermittelte Tageswerte.
     *
     * @throws ValidationException Bei doppelten, ungültigen oder unzulässigen Tagen.
     */
    public function synchronizeForAbsence(Absence $absence, array $configuration): void
    {
        $allowedDates = $this->selectableDatesAfter($absence->to);
        $allowed = array_fill_keys($allowedDates, true);
        $submitted = [];

        foreach ($configuration as $item) {
            $date = $item['date'] ?? null;
            if (! is_string($date) || ! isset($allowed[$date]) || isset($submitted[$date])) {
                throw ValidationException::withMessages([
                    'funeral_availability' => 'Die Beerdigungsverfügbarkeit enthält einen ungültigen oder doppelten Tag.',
                ]);
            }

            foreach (['morning', 'local_standard', 'afternoon'] as $period) {
                if (! is_bool($item[$period] ?? null)) {
                    throw ValidationException::withMessages([
                        'funeral_availability' => 'Jedes Zeitfenster muss als verfügbar oder nicht verfügbar angegeben werden.',
                    ]);
                }
            }

            $submitted[$date] = $item;
        }

        /** @var Collection<string, FuneralAvailability> $existing */
        $existing = $absence->funeralAvailabilities()->get()->keyBy(
            static fn (FuneralAvailability $availability): string => $availability->date
        );
        $now = now();
        $rows = [];
        foreach ($allowedDates as $date) {
            $item = $submitted[$date] ?? null;
            $previous = $existing->get($date);
            $rows[] = [
                'absence_id' => $absence->id,
                'date' => $date,
                'morning_available' => $item['morning'] ?? ($previous instanceof FuneralAvailability ? $previous->morning_available : true),
                'local_standard_available' => $item['local_standard'] ?? ($previous instanceof FuneralAvailability ? $previous->local_standard_available : true),
                'afternoon_available' => $item['afternoon'] ?? ($previous instanceof FuneralAvailability ? $previous->afternoon_available : true),
                'created_at' => $previous instanceof FuneralAvailability ? $previous->created_at : $now,
                'updated_at' => $now,
            ];
        }

        $absence->funeralAvailabilities()->whereNotIn('date', $allowedDates)->delete();
        $absence->funeralAvailabilities()->upsert(
            $rows,
            ['absence_id', 'date'],
            ['morning_available', 'local_standard_available', 'afternoon_available', 'updated_at']
        );
    }

    /**
     * Ermittelt tagesweite Einschränkungen, ohne vertrauliche Abwesenheitsgründe auszugeben.
     *
     * Die manuelle Konfiguration wird nicht verändert. Abwesenheiten und
     * Gottesdienste werden gesammelt für den gesamten Zeitraum geladen.
     *
     * @param  Absence  $absence  Bezugsabwesenheit.
     * @return array<string, list<string>> Einschränkungen nach ISO-Datum.
     */
    public function automaticRestrictionsForAbsence(Absence $absence): array
    {
        $dates = $this->selectableDatesAfter($absence->to);
        if ($dates === []) {
            return [];
        }

        $firstDate = CarbonImmutable::parse($dates[0], 'Europe/Berlin');
        $lastDate = CarbonImmutable::parse($dates[array_key_last($dates)], 'Europe/Berlin');
        $fromUtc = $firstDate->startOfDay()->setTimezone('UTC');
        $toUtc = $lastDate->endOfDay()->setTimezone('UTC');
        $userId = $absence->user_id;

        $otherAbsences = Absence::query()
            ->without(['user', 'replacements', 'attachments'])
            ->where('user_id', $userId)
            ->whereKeyNot($absence->id)
            ->where('from', '<=', $toUtc)
            ->where('to', '>=', $fromUtc)
            ->get(['id', 'from', 'to']);
        $services = Service::query()
            ->setEagerLoads([])
            ->whereBetween('date', [$fromUtc, $toUtc])
            ->whereHas('pastors', static fn (Builder $query) => $query->whereKey($userId))
            ->get(['id', 'date']);

        $restrictions = [];
        foreach ($dates as $date) {
            $localDate = CarbonImmutable::parse($date, 'Europe/Berlin');
            foreach ($otherAbsences as $otherAbsence) {
                if ($localDate->betweenIncluded(
                    CarbonImmutable::instance($otherAbsence->from)->setTimezone('Europe/Berlin')->startOfDay(),
                    CarbonImmutable::instance($otherAbsence->to)->setTimezone('Europe/Berlin')->startOfDay()
                )) {
                    $restrictions[$date][] = 'absence';
                    break;
                }
            }

            foreach ($services as $service) {
                if ($service->date !== null && CarbonImmutable::instance($service->date)->setTimezone('Europe/Berlin')->toDateString() === $date) {
                    $restrictions[$date][] = 'existing_service';
                    break;
                }
            }
        }

        return $restrictions;
    }

    /**
     * Ermittelt wirksame Zeitfenster für mehrere Personen an einem Kalendertag.
     *
     * Abwesenheiten und Gottesdienste sperren alle drei Fenster dynamisch.
     * Überlappende manuelle Konfigurationen werden konservativ zusammengeführt:
     * Nichtverfügbarkeit hat Vorrang.
     *
     * @param  Collection<int, User>  $users  Zu prüfende Personen.
     * @param  string  $date  ISO-Kalendertag in Europe/Berlin.
     * @param  int|null  $excludedServiceId  Gottesdienst, der nicht als Konflikt gelten soll.
     * @return list<array{id: int, name: string, phone: string|null, email: string|null, status: string, available: bool, reasons: list<string>, time_windows: array{morning: bool, local_standard: bool, afternoon: bool}}> Verfügbarkeiten.
     */
    public function availabilityForUsers(Collection $users, string $date, ?int $excludedServiceId = null): array
    {
        if ($users->isEmpty()) {
            return [];
        }

        $localDate = CarbonImmutable::parse($date, 'Europe/Berlin')->startOfDay();
        $fromUtc = $localDate->setTimezone('UTC');
        $toUtc = $localDate->endOfDay()->setTimezone('UTC');
        $priorLimitUtc = $localDate->subDays(14)->setTimezone('UTC');
        $userIds = [];
        foreach ($users as $user) {
            $userId = $user->getKey();
            if (is_numeric($userId)) {
                $userIds[] = (int) $userId;
            }
        }

        $absenceUserIds = Absence::query()
            ->without(['user', 'replacements', 'attachments'])
            ->whereIn('user_id', $userIds)
            ->where('from', '<=', $toUtc)
            ->where('to', '>=', $fromUtc)
            ->pluck('user_id')
            ->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)
            ->unique()
            ->all();

        $serviceUserIds = DB::table('service_user')
            ->join('services', 'services.id', '=', 'service_user.service_id')
            ->whereIn('service_user.user_id', $userIds)
            ->where('service_user.category', 'P')
            ->whereBetween('services.date', [$fromUtc, $toUtc])
            ->when($excludedServiceId !== null, static fn (QueryBuilder $query) => $query->where('services.id', '!=', $excludedServiceId))
            ->pluck('service_user.user_id')
            ->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)
            ->unique()
            ->all();
        $manualRows = FuneralAvailability::query()
            ->join('absences', 'absences.id', '=', 'funeral_availabilities.absence_id')
            ->whereIn('absences.user_id', $userIds)
            ->whereDate('funeral_availabilities.date', $localDate->toDateString())
            ->where('absences.to', '>=', $priorLimitUtc)
            ->where('absences.to', '<', $fromUtc)
            ->get([
                'absences.user_id',
                'funeral_availabilities.morning_available',
                'funeral_availabilities.local_standard_available',
                'funeral_availabilities.afternoon_available',
            ]);
        $manualByUser = [];
        foreach ($manualRows as $row) {
            $joinedUserId = data_get($row, 'user_id');
            if (! is_numeric($joinedUserId)) {
                continue;
            }
            $userId = (int) $joinedUserId;
            $manualByUser[$userId] ??= ['morning' => true, 'local_standard' => true, 'afternoon' => true];
            $manualByUser[$userId]['morning'] = $manualByUser[$userId]['morning'] && (bool) data_get($row, 'morning_available');
            $manualByUser[$userId]['local_standard'] = $manualByUser[$userId]['local_standard'] && (bool) data_get($row, 'local_standard_available');
            $manualByUser[$userId]['afternoon'] = $manualByUser[$userId]['afternoon'] && (bool) data_get($row, 'afternoon_available');
        }

        $results = [];
        foreach ($users as $user) {
            $windows = $manualByUser[$user->id] ?? ['morning' => true, 'local_standard' => true, 'afternoon' => true];
            $reasons = [];
            if (in_array((int) $user->id, $absenceUserIds, true)) {
                $reasons[] = 'absence';
            }
            if (in_array((int) $user->id, $serviceUserIds, true)) {
                $reasons[] = 'existing_service';
            }
            if (in_array(false, $windows, true)) {
                $reasons[] = 'manual_unavailability';
            }

            $hasAutomaticRestriction = in_array('absence', $reasons, true)
                || in_array('existing_service', $reasons, true);
            if ($hasAutomaticRestriction) {
                $windows = ['morning' => false, 'local_standard' => false, 'afternoon' => false];
            }
            $availableCount = count(array_filter($windows));
            $status = $availableCount === 3 ? 'available' : ($availableCount > 0 ? 'limited' : 'unavailable');
            $results[] = [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'status' => $status,
                'available' => $availableCount > 0,
                'reasons' => $reasons,
                'time_windows' => $windows,
            ];
        }

        return $results;
    }

    /**
     * Liefert die Kalenderübersicht nach dem Ende eines Poolmaster-Dienstes.
     *
     * Der Planungshorizont und die Verfügbarkeitszeiträume nach Abwesenheiten
     * werden unabhängig berechnet; zurückgegeben wird nur ihre Schnittmenge.
     *
     * @param  Poolmaster  $poolmaster  Aktiver Poolmaster-Dienst.
     * @param  User  $pastor  Regulär zuständige Pfarrer:in.
     * @return array{days: list<array{date: string, morning: bool, local_standard: bool, afternoon: bool, reasons: list<string>}>, direct_contact_required: bool} Kalender oder direkter Kontaktbedarf.
     */
    public function afterPoolmasterAvailability(Poolmaster $poolmaster, User $pastor): array
    {
        $dates = $this->selectableDatesAfter($poolmaster->end);
        if ($dates === []) {
            return ['days' => [], 'direct_contact_required' => true];
        }

        $firstDate = CarbonImmutable::parse($dates[0], 'Europe/Berlin');
        $lastDate = CarbonImmutable::parse($dates[array_key_last($dates)], 'Europe/Berlin');
        $absenceFrom = $firstDate->subDays(14)->startOfDay()->setTimezone('UTC');
        $absenceTo = $lastDate->subDay()->endOfDay()->setTimezone('UTC');
        $absences = Absence::query()
            ->without(['user', 'replacements', 'attachments'])
            ->where('user_id', $pastor->id)
            ->whereBetween('to', [$absenceFrom, $absenceTo])
            ->get(['id', 'to']);

        $days = [];
        foreach ($dates as $date) {
            $localDate = CarbonImmutable::parse($date, 'Europe/Berlin');
            $hasRelevantAbsence = false;
            foreach ($absences as $absence) {
                $absenceEnd = CarbonImmutable::instance($absence->to)->setTimezone('Europe/Berlin')->startOfDay();
                if ($absenceEnd->lessThan($localDate) && $absenceEnd->greaterThanOrEqualTo($localDate->subDays(14))) {
                    $hasRelevantAbsence = true;
                    break;
                }
            }
            if (! $hasRelevantAbsence) {
                continue;
            }

            $availability = $this->availabilityForUsers(new Collection([$pastor]), $date)[0];
            $days[] = [
                'date' => $date,
                'morning' => $availability['time_windows']['morning'],
                'local_standard' => $availability['time_windows']['local_standard'],
                'afternoon' => $availability['time_windows']['afternoon'],
                'reasons' => $availability['reasons'],
            ];
        }

        return ['days' => $days, 'direct_contact_required' => $days === []];
    }
}
