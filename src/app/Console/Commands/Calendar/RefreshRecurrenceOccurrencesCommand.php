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

use App\Calendar\Services\RecurrenceMaterializationService;
use Illuminate\Console\Command;

/**
 * Erweitert materialisierte Serienvorkommen in den rollierenden Horizont hinein.
 */
class RefreshRecurrenceOccurrencesCommand extends Command
{
    protected $signature = 'calendar:recurrence:refresh';

    protected $description = 'Materialisiert Terminserien im rollierenden Kalenderhorizont neu';

    /**
     * Synchronisiert alle wiederkehrenden Gottesdienste idempotent.
     */
    public function handle(RecurrenceMaterializationService $materialization): int
    {
        $count = $materialization->syncAll();
        $this->info($count.' wiederkehrende Gottesdienste aktualisiert.');

        return self::SUCCESS;
    }
}
