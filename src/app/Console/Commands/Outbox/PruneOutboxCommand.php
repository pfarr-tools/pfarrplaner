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

namespace App\Console\Commands\Outbox;

use App\Outbox\OutboxService;
use Illuminate\Console\Command;

/**
 * Entfernt erfolgreich zugestellte Outbox-Nachrichten nach der Aufbewahrungsfrist.
 */
class PruneOutboxCommand extends Command
{
    protected $signature = 'outbox:prune {--days=30 : Aufbewahrungstage erfolgreicher Nachrichten}';

    protected $description = 'Entfernt erfolgreich zugestellte Outbox-Nachrichten';

    /**
     * Führt den Befehl aus.
     */
    public function handle(OutboxService $outbox): int
    {
        $daysOption = $this->option('days');
        $days = is_numeric($daysOption) ? max(0, (int) $daysOption) : 30;
        $count = $outbox->prune($days);
        $this->info($count.' Outbox-Nachricht(en) entfernt.');

        return self::SUCCESS;
    }
}
