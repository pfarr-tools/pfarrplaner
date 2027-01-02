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

namespace App\Services;

use App\GraphQL\Auth\GraphqlScope;
use App\Models\People\User;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Sanctum\PersonalAccessToken;

/** Resolve a Sanctum or legacy API credential to its owning user. */
class ApiTokenAuthenticator
{
    /**
     * Findet den Benutzer für allgemeine Legacy- und API-Zugriffe.
     *
     * GraphQL-Lesetokens und reine Kalenderfeed-Tokens sind technisch getrennte
     * Credentials und werden hier nicht als allgemeine API-Tokens akzeptiert.
     *
     * @param  string|null  $token  Bearer credential received with the request.
     * @return User|null The authenticated user, or null when the token is invalid.
     */
    public static function findUser(?string $token): ?User
    {
        return self::resolveUser($token, false);
    }

    /**
     * Findet den Benutzer für einen iCalendar-Feed.
     *
     * Feed-Tokens (`calendar:feed`) und allgemeine Legacy-/Wildcard-Tokens
     * bleiben für ICS-Links zulässig; persönliche GraphQL-Lesetokens sind dort
     * ausgeschlossen.
     *
     * @param  string|null  $token  Vorgelegter Tokenwert.
     * @return User|null Gefundener Benutzer oder null.
     */
    public static function findUserForCalendarFeed(?string $token): ?User
    {
        return self::resolveUser($token, true);
    }

    /**
     * Findet den Benutzer für eine CalDAV-Basic-Anmeldung.
     *
     * Kalenderfeed-Tokens mit der Fähigkeit `calendar:feed` sind absichtlich
     * auf den jeweiligen ICS-Link beschränkt und dürfen nicht als
     * CalDAV-Zugangsdaten mit Zugriff auf alle Kalenderverbindungen dienen.
     * Persönliche GraphQL-Lesetokens werden ebenfalls abgelehnt.
     *
     * @param  string|null  $token  Vorgelegter Tokenwert.
     * @return User|null Gefundener Benutzer oder null bei ungültigem oder gesperrtem Token.
     */
    public static function findUserForCalDav(?string $token): ?User
    {
        return self::resolveUser($token, false);
    }

    /**
     * Löst einen Legacy- oder Sanctum-Token optional mit Feed-Freigabe auf.
     *
     * @param  string|null  $token  Vorgelegter Tokenwert.
     * @param  bool  $allowCalendarFeed  Ob reine Kalenderfeed-Tokens zulässig sind.
     * @return User|null Gefundener Benutzer oder null.
     */
    private static function resolveUser(?string $token, bool $allowCalendarFeed): ?User
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        $user = User::query()
            ->where(function (Builder $query) use ($token) {
                $query->where('api_token', $token)
                    ->orWhere('api_token', hash('sha256', $token));
            })
            ->first();

        if ($user !== null) {
            return $user;
        }

        $personalAccessToken = PersonalAccessToken::findToken($token);
        if (! $personalAccessToken instanceof PersonalAccessToken) {
            return null;
        }
        $abilities = $personalAccessToken->abilities;
        if (GraphqlScope::containsReadScope($abilities)) {
            return null;
        }
        if (! $allowCalendarFeed && is_array($abilities) && in_array('calendar:feed', $abilities, true)) {
            return null;
        }
        $tokenable = $personalAccessToken->tokenable;

        return $tokenable instanceof User ? $tokenable : null;
    }
}
