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
 * Behebt Abweichungen des Calendar Read Models gegenüber den Projectors.
 */
class RepairCalendarCommand extends Command
{
    protected $signature = 'calendar:repair {--type= : Optionaler Quellalias} {--source= : Optionaler Quelldatensatz (benötigt --type)}';

    protected $description = 'Repariert Abweichungen im Calendar Read Model';

    /**
     * Führt die Reparatur von Abweichungen aus.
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

        $result = $projection->repair($type, $source);
        $this->info(sprintf(
            'Kalender repariert: %d angelegt, %d aktualisiert, %d entfernt, %d unverändert.',
            $result->inserted,
            $result->updated,
            $result->deleted,
            $result->unchanged,
        ));

        return self::SUCCESS;
    }
}
