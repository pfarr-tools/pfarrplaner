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

namespace App\Console\Commands\Calendar;

use App\Calendar\Services\CalendarProjectionService;
use App\Calendar\Services\HolidayDataImportService;
use App\Calendar\Services\RecurrenceMaterializationService;
use Illuminate\Console\Command;
use JsonException;

/**
 * Importiert lokale Ferien-/Feiertagsdaten und erneuert betroffene Projektionen.
 */
class ImportHolidaysCommand extends Command
{
    protected $signature = 'calendar:holidays:import {file : Pfad zur JSON-Datei}';

    protected $description = 'Importiert versionierte Ferien- und Feiertagsdaten aus einer JSON-Datei';

    /**
     * Liest die Datei, importiert sie und aktualisiert Serienprojektionen.
     */
    public function handle(
        HolidayDataImportService $importService,
        RecurrenceMaterializationService $materialization,
        CalendarProjectionService $projection,
    ): int {
        $file = $this->argument('file');
        if (! is_string($file) || ! is_file($file) || ! is_readable($file)) {
            $this->error('Datei ist nicht lesbar.');

            return self::FAILURE;
        }
        try {
            $decoded = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->error('Datei enthält kein gültiges JSON.');

            return self::FAILURE;
        }
        if (! is_array($decoded)) {
            $this->error('Datei enthält kein JSON-Objekt.');

            return self::FAILURE;
        }
        /** @var array<string, mixed> $payload */
        $payload = $decoded;
        $counts = $importService->import($payload);
        $materialization->syncAll();
        $projection->projectAll('service');
        $this->info(sprintf(
            'Importiert: %d Ferienzeiträume, %d Feiertage, %d Abdeckungsnachweise.',
            $counts['school'],
            $counts['public'],
            $counts['coverages'],
        ));

        return self::SUCCESS;
    }
}
