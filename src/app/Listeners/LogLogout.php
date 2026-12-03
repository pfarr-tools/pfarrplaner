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

namespace App\Listeners;

use App\Services\SecurityEventLogger;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

/** Protokolliert Abmeldungen als Teil der Anmeldeereignisse. */
final class LogLogout
{
    /**
     * Erzeugt den Listener mit dem zentralen Sicherheits-Logger.
     *
     * @param  SecurityEventLogger  $logger  Zentraler Schreiber für Sicherheitsereignisse
     */
    public function __construct(private readonly SecurityEventLogger $logger) {}

    /**
     * Schreibt das Abmeldeereignis für ein bekanntes Konto.
     *
     * Laravel übergibt dem Listener nur das Ereignis. Die aktuelle Anfrage wird
     * daher aus dem Container bezogen, damit Route und Quelle erhalten bleiben.
     *
     * @param  Logout  $event  Laravel-Abmeldeereignis mit dem betroffenen Konto
     */
    public function handle(Logout $event): void
    {
        if (! $event->user instanceof Authenticatable) {
            return;
        }

        /** @var Request $request */
        $request = app(Request::class);

        $this->logger->logout($event->user, $request);
    }
}
