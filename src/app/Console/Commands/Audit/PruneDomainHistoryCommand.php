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

namespace App\Console\Commands\Audit;

use App\Audit\DomainHistoryService;
use Illuminate\Console\Command;

/**
 * Entfernt alte Einträge der fachlichen Historie gemäß Aufbewahrungsfrist.
 */
class PruneDomainHistoryCommand extends Command
{
    protected $signature = 'history:prune {--days=90 : Aufbewahrungstage der fachlichen Historie}';

    protected $description = 'Bereinigt alte fachliche Historieneinträge';

    /**
     * Führt die Historienbereinigung aus.
     */
    public function handle(DomainHistoryService $history): int
    {
        $daysOption = $this->option('days');
        $deleted = is_numeric($daysOption)
            ? $history->prune(max(0, (int) $daysOption))
            : $history->pruneExpired();
        $this->info($deleted.' Historieneinträge entfernt.');

        return self::SUCCESS;
    }
}
