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

namespace App\Jobs;

use App\Outbox\OutboxService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Stellt eine einzelne Outbox-Nachricht über die Queue zu.
 */
class ProcessOutboxMessage implements ShouldQueue
{
    use Queueable;

    /**
     * @param  int  $messageId  Kennung der Outbox-Nachricht.
     */
    public function __construct(public readonly int $messageId) {}

    /**
     * Verarbeitet die Nachricht; fachliche Fehler werden in der Outbox geplant.
     */
    public function handle(OutboxService $outbox): void
    {
        $outbox->process($this->messageId);
    }
}
