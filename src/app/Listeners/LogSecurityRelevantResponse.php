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
use App\Support\LoggingSecurityEventMap;
use Illuminate\Foundation\Http\Events\RequestHandled;

/**
 * Erfasst abgelehnte Sicherheitskontrollen und administrative Wiederherstellungen.
 *
 * Der Listener arbeitet ausschließlich mit Status und Routenname der Antwort.
 * Anfrageinhalte werden nicht gelesen und damit auch nicht protokolliert.
 */
final class LogSecurityRelevantResponse
{
    /**
     * Erzeugt den Listener mit dem zentralen Sicherheits-Logger.
     *
     * @param  SecurityEventLogger  $logger  Zentraler Schreiber für Sicherheitsereignisse
     */
    public function __construct(private readonly SecurityEventLogger $logger) {}

    /**
     * Ordnet eine fertige HTTP-Antwort dem Sicherheitsereigniskatalog zu.
     *
     * @param  RequestHandled  $event  Ereignis mit Anfrage und fertiger Antwort
     */
    public function handle(RequestHandled $event): void
    {
        $request = $event->request;
        $status = $event->response->getStatusCode();
        $descriptor = LoggingSecurityEventMap::forResponse($request, $status);

        if ($descriptor !== null) {
            $this->logger->recordResponse($descriptor, $request, $status);

            return;
        }

        $route = $request->route()?->getName();
        if ($route === 'user.two-factor.recover' && $status >= 300 && $status < 400) {
            $this->logger->adminRecovery($request);
        }
    }
}
