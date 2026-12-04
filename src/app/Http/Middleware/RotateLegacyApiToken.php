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

namespace App\Http\Middleware;

use App\Http\Middleware\Support\LegacyApiTokenRotation;
use App\Models\People\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rotiert eine Legacy-Zugangsdaten beim ersten Bearer-Header-Login.
 *
 * Die Middleware läuft nach der API-Authentifizierung und gibt das neue
 * persönliche Sanctum-Token genau einmal im Antwort-Header zurück. Das alte
 * Bearer-Token bleibt während der konfigurierten Gnadenfrist nutzbar und wird
 * danach vom Legacy-Guard abgelehnt.
 */
class RotateLegacyApiToken
{
    /**
     * Ergänzt die Antwort eines Legacy-Logins um das rotierte Token.
     *
     * @param  Request  $request  Eingehende, bereits authentifizierte Anfrage.
     * @param  Closure(Request): Response  $next  Fortsetzung der Middleware-Kette.
     * @return Response Antwort mit optionalem Rotations-Header.
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $userId = $request->attributes->get(LegacyApiTokenRotation::LEGACY_USER_ATTRIBUTE);
        if (! is_int($userId) && ! is_string($userId)) {
            return $response;
        }

        $user = User::query()->find((int) $userId);
        if (! $user instanceof User) {
            return $response;
        }

        $plainTextToken = LegacyApiTokenRotation::rotate($user);
        if (is_string($plainTextToken)) {
            $response->headers->set(LegacyApiTokenRotation::header(), $plainTextToken);
        }

        return $response;
    }
}
