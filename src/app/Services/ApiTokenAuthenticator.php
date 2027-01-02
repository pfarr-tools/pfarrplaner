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

use App\Models\People\User;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Sanctum\PersonalAccessToken;

/** Resolve a Sanctum or legacy API credential to its owning user. */
class ApiTokenAuthenticator
{
    /**
     * Find the user authenticated by a Sanctum personal token or legacy API token.
     *
     * Legacy values may be stored as plaintext or as SHA-256 hashes. Hashing the
     * supplied value on lookup preserves clients that hold the original token.
     *
     * @param  string|null  $token  Bearer credential received with the request.
     * @return User|null The authenticated user, or null when the token is invalid.
     */
    public static function findUser(?string $token): ?User
    {
        return self::resolveUser($token, false);
    }

    /**
     * Findet den Benutzer für eine CalDAV-Basic-Anmeldung.
     *
     * Kalenderfeed-Tokens mit der Fähigkeit `calendar:feed` sind absichtlich
     * auf den jeweiligen ICS-Link beschränkt und dürfen nicht als
     * CalDAV-Zugangsdaten mit Zugriff auf alle Kalenderverbindungen dienen.
     *
     * @param  string|null  $token  Vorgelegter Tokenwert.
     * @return User|null Gefundener Benutzer oder null bei ungültigem oder gesperrtem Token.
     */
    public static function findUserForCalDav(?string $token): ?User
    {
        return self::resolveUser($token, true);
    }

    /**
     * Löst einen Legacy- oder Sanctum-Token optional ohne Feed-Tokens auf.
     *
     * @param  string|null  $token  Vorgelegter Tokenwert.
     * @param  bool  $rejectCalendarFeedTokens  Ob reine Kalenderfeed-Tokens abgelehnt werden.
     * @return User|null Gefundener Benutzer oder null.
     */
    private static function resolveUser(?string $token, bool $rejectCalendarFeedTokens): ?User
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
        if ($rejectCalendarFeedTokens && is_array($abilities) && in_array('calendar:feed', $abilities, true)) {
            return null;
        }
        $tokenable = $personalAccessToken->tokenable;

        return $tokenable instanceof User ? $tokenable : null;
    }
}
