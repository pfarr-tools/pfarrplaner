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
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

/** Protokolliert erfolgreiche Anmeldungen aller Verfahren ohne Zugangsdaten. */
final class LogSuccessfulLogin
{
    /**
     * Erzeugt den Listener mit dem zentralen Sicherheits-Logger.
     *
     * @param  SecurityEventLogger  $logger  Zentraler Schreiber für Sicherheitsereignisse
     */
    public function __construct(private readonly SecurityEventLogger $logger) {}

    /**
     * Schreibt das Erfolgsereignis mit dem aus der Route ableitbaren Verfahren.
     *
     * Laravel übergibt dem Listener nur das Ereignis. Die aktuelle Anfrage wird
     * daher aus dem Container bezogen, damit Verfahren und Quelle erhalten
     * bleiben.
     *
     * @param  Login  $event  Laravel-Anmeldeereignis mit dem angemeldeten Konto
     */
    public function handle(Login $event): void
    {
        if (! $event->user instanceof Authenticatable) {
            return;
        }

        /** @var Request $request */
        $request = app(Request::class);

        $this->logger->authenticationSucceeded(
            $event->user,
            LoggingSecurityEventMap::mechanismForRoute($request),
            $request,
        );
    }
}
