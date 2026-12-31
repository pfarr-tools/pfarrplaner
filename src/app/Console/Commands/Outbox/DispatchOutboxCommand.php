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
 * Stellt fällige Outbox-Nachrichten der Queue zu.
 */
class DispatchOutboxCommand extends Command
{
    protected $signature = 'outbox:dispatch {--limit=100 : Maximale Anzahl fälliger Nachrichten}';

    protected $description = 'Stellt fällige Outbox-Nachrichten der Queue zu';

    /**
     * Führt den Befehl aus.
     */
    public function handle(OutboxService $outbox): int
    {
        $limitOption = $this->option('limit');
        $limit = is_numeric($limitOption) ? max(1, (int) $limitOption) : 100;
        $count = $outbox->dispatchDue($limit);
        $this->info($count.' Outbox-Nachricht(en) zugestellt.');

        return self::SUCCESS;
    }
}
