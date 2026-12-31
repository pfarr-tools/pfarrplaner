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
use Illuminate\Console\Command;

/**
 * Prüft das Calendar Read Model auf Abweichungen gegenüber den Projectors.
 */
class VerifyCalendarCommand extends Command
{
    protected $signature = 'calendar:verify {--type= : Optionaler Quellalias} {--source= : Optionaler Quelldatensatz (benötigt --type)}';

    protected $description = 'Prüft das Calendar Read Model auf Drift gegenüber den fachlichen Quellen';

    /**
     * Prüft auf Drift und setzt den passenden Exit-Code.
     */
    public function handle(CalendarProjectionService $projection): int
    {
        $typeOption = $this->option('type');
        $type = is_string($typeOption) && $typeOption !== '' ? $typeOption : null;
        $sourceOption = $this->option('source');
        $source = is_string($sourceOption) && $sourceOption !== '' ? $sourceOption : null;
        if ($source !== null && $type === null) {
            $this->error('--source benötigt --type.');

            return self::FAILURE;
        }

        $result = $projection->verify($type, $source);
        $this->line(sprintf(
            'Kalenderprüfung: %d fehlend, %d abweichend, %d veraltet, %d unverändert.',
            $result->inserted,
            $result->updated,
            $result->deleted,
            $result->unchanged,
        ));
        if ($result->hasChanges()) {
            $this->warn('Es wurde Kalender-Drift festgestellt; calendar:repair kann ihn beheben.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
