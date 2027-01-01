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

use App\Models\Calendar\CalendarHolidayCoverage;
use App\Models\Calendar\PublicHoliday;
use App\Models\Calendar\SchoolHolidayPeriod;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Importiert lokale, versionierte Ferien- und Feiertagsdaten je Bundesland.
 */
class HolidayDataImportService
{
    /**
     * Importiert die strukturierten Daten idempotent und ersetzt betroffene Jahrgänge.
     *
     * @param  array<string, mixed>  $payload  Versionierte Ferien-/Feiertagsdaten.
     * @return array{school:int, public:int, coverages:int} Anzahl importierter Datensätze.
     */
    public function import(array $payload): array
    {
        $source = isset($payload['source']) && is_string($payload['source']) && $payload['source'] !== ''
            ? $payload['source']
            : 'local';
        $states = $payload['states'] ?? null;
        if (! is_array($states)) {
            throw new InvalidArgumentException('states muss ein Objekt nach Bundesland enthalten.');
        }
        $counts = ['school' => 0, 'public' => 0, 'coverages' => 0];
        $this->transaction(function () use ($states, $source, &$counts): void {
            foreach ($states as $state => $years) {
                if (! is_string($state) || $state === '' || ! is_array($years)) {
                    continue;
                }
                foreach ($years as $year => $data) {
                    if (! is_numeric($year) || ! is_array($data)) {
                        continue;
                    }
                    $yearInt = (int) $year;
                    $from = CarbonImmutable::parse(sprintf('%04d-01-01', $yearInt), 'UTC');
                    $to = $from->addYear();
                    if (array_key_exists('school', $data)) {
                        if (! is_array($data['school'])) {
                            throw new InvalidArgumentException('school muss eine Liste enthalten.');
                        }
                        SchoolHolidayPeriod::query()
                            ->where('state', $state)
                            ->where('starts_on', '>=', $from->toDateString())
                            ->where('starts_on', '<', $to->toDateString())
                            ->delete();
                        foreach ($data['school'] as $period) {
                            if (! is_array($period)) {
                                throw new InvalidArgumentException('Ferieneintrag muss ein Objekt sein.');
                            }
                            $name = $this->requiredString($period, 'name');
                            $starts = $this->requiredDate($period, 'starts_on');
                            $ends = $this->requiredDate($period, 'ends_on');
                            if ($ends < $starts) {
                                throw new InvalidArgumentException('Ferienende darf nicht vor Ferienbeginn liegen.');
                            }
                            SchoolHolidayPeriod::query()->create([
                                'state' => $state,
                                'name' => $name,
                                'starts_on' => $starts,
                                'ends_on' => $ends,
                                'source' => $source,
                            ]);
                            $counts['school']++;
                        }
                        $this->coverage($state, $yearInt, 'school', $source);
                        $counts['coverages']++;
                    }
                    if (array_key_exists('public', $data)) {
                        if (! is_array($data['public'])) {
                            throw new InvalidArgumentException('public muss eine Liste enthalten.');
                        }
                        PublicHoliday::query()
                            ->where('state', $state)
                            ->where('date', '>=', $from->toDateString())
                            ->where('date', '<', $to->toDateString())
                            ->delete();
                        foreach ($data['public'] as $holiday) {
                            if (! is_array($holiday)) {
                                throw new InvalidArgumentException('Feiertagseintrag muss ein Objekt sein.');
                            }
                            $name = $this->requiredString($holiday, 'name');
                            $date = $this->requiredDate($holiday, 'date');
                            PublicHoliday::query()->create([
                                'state' => $state,
                                'name' => $name,
                                'date' => $date,
                                'source' => $source,
                            ]);
                            $counts['public']++;
                        }
                        $this->coverage($state, $yearInt, 'public', $source);
                        $counts['coverages']++;
                    }
                }
            }
        });

        return $counts;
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
     * Legt den Abdeckungsnachweis für Bundesland, Jahr und Art an.
     */
    private function coverage(string $state, int $year, string $kind, string $source): void
    {
        CalendarHolidayCoverage::query()->updateOrCreate(
            ['state' => $state, 'year' => $year, 'kind' => $kind],
            ['source' => $source, 'imported_at' => now()],
        );
    }

    /**
     * Liest einen erforderlichen Textwert.
     *
     * @param  array<array-key, mixed>  $data  Datensatz.
     */
    private function requiredString(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (! is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException($key.' ist erforderlich.');
        }

        return trim($value);
    }

    /**
     * Validiert ein ISO-Datum.
     *
     * @param  array<array-key, mixed>  $data  Datensatz.
     */
    private function requiredDate(array $data, string $key): string
    {
        $value = $this->requiredString($data, $key);
        $date = CarbonImmutable::createFromFormat('Y-m-d', $value);
        if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($key.' muss im Format YYYY-MM-DD vorliegen.');
        }

        return $value;
    }
}
