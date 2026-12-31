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

use App\Calendar\Services\CalendarSyncService;
use Illuminate\Console\Command;

/**
 * Entfernt alte Änderungshistorie und abgelaufene Kalender-Sync-Tokens.
 */
class PruneCalendarSyncCommand extends Command
{
    protected $signature = 'calendar:sync:prune {--days=30 : Aufbewahrungstage für Historie und Tokens}';

    protected $description = 'Bereinigt alte Kalender-Änderungshistorie und Sync-Tokens';

    /**
     * Entfernt alte Änderungshistorie und abgelaufene Tokens.
     */
    public function handle(CalendarSyncService $sync): int
    {
        $daysOption = $this->option('days');
        $days = is_numeric($daysOption) ? max(0, (int) $daysOption) : 30;
        $count = $sync->prune($days, $days);
        $this->info($count.' Kalender-Synchronisationsdatensätze entfernt.');

        return self::SUCCESS;
    }
}
