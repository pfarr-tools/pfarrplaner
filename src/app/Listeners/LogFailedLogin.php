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
use Illuminate\Auth\Events\Failed;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

/** Protokolliert fehlgeschlagene Anmeldeversuche ohne die übergebenen Zugangsdaten. */
final class LogFailedLogin
{
    /**
     * Erzeugt den Listener mit dem zentralen Sicherheits-Logger.
     *
     * @param  SecurityEventLogger  $logger  Zentraler Schreiber für Sicherheitsereignisse
     */
    public function __construct(private readonly SecurityEventLogger $logger) {}

    /**
     * Schreibt das Misserfolgsereignis; das credentials-Feld wird bewusst ignoriert.
     *
     * Laravel übergibt dem Listener nur das Ereignis. Die aktuelle Anfrage wird
     * daher aus dem Container bezogen, damit Verfahren und Quelle erhalten
     * bleiben.
     *
     * @param  Failed  $event  Laravel-Ereignis mit Konto und nicht zu protokollierenden Zugangsdaten
     */
    public function handle(Failed $event): void
    {
        /** @var Request $request */
        $request = app(Request::class);

        $user = $event->user instanceof Authenticatable ? $event->user : null;

        $this->logger->authenticationFailed(
            LoggingSecurityEventMap::mechanismForRoute($request),
            SecurityEventLogger::REASON_INVALID_CREDENTIALS,
            $request,
            $user,
        );
    }
}
