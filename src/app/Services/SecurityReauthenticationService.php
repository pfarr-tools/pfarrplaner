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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use RoundlyConsulting\TwoFactor\Exceptions\TwoFactorRateLimitedException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Prüft die kürzliche Authentifizierung für sicherheitsrelevante Kontoänderungen.
 *
 * Die Bestätigung nutzt ausschließlich den vorhandenen TOTP- beziehungsweise
 * Recovery-Code-Weg des Zwei-Faktor-Pakets. Es wird keine neue Passwortlogik
 * eingeführt; Konten ohne eigenen Faktor bestätigen sich durch eine erneute
 * Anmeldung über einen der bestehenden Anmeldewege.
 */
class SecurityReauthenticationService
{
    /** Sitzungsschlüssel für die letzte erfolgreiche Identitätsbestätigung. */
    public const MARKER_KEY = 'security.reauthenticated_at';

    /**
     * Prüft, ob die Identität innerhalb des konfigurierten Zeitfensters bestätigt wurde.
     *
     * Eine frisch begonnene Sitzung gilt als kürzlich authentifiziert. Das
     * berücksichtigt alle bestehenden Anmeldewege, ohne dass ein zweiter
     * Bestätigungsweg für Konten ohne TOTP erfunden werden müsste.
     *
     * @param  Request  $request  Aktuelle Anfrage mit Sitzung.
     * @param  User  $user  Benutzerkonto, dessen Änderung geprüft wird.
     * @return bool True bei ausreichend frischer Authentifizierung.
     */
    public function isFresh(Request $request, User $user): bool
    {
        $threshold = now()->subMinutes($this->window())->getTimestamp();
        $marker = $request->session()->get(self::MARKER_KEY);
        $markerUserId = is_array($marker) ? ($marker['user_id'] ?? null) : null;
        $markerAt = is_array($marker) ? ($marker['at'] ?? null) : null;
        $userKey = $user->getKey();
        if (
            (is_int($markerUserId) || is_string($markerUserId))
            && (is_int($userKey) || is_string($userKey))
            && (string) $markerUserId === (string) $userKey
            && is_numeric($markerAt)
            && (int) $markerAt >= $threshold
        ) {
            return true;
        }

        $startedAt = $request->session()->get(SessionRegistryService::STARTED_AT_KEY);

        return is_numeric($startedAt) && (int) $startedAt >= $threshold;
    }

    /**
     * Merkt sich eine erfolgreiche Bestätigung für die laufende Sitzung.
     *
     * @param  Request  $request  Aktuelle Anfrage mit Sitzung.
     * @param  User  $user  Bestätigtes Benutzerkonto.
     * @param  string  $method  Kurzbezeichnung des verwendeten Anmeldefaktors.
     */
    public function markFresh(Request $request, User $user, string $method): void
    {
        $request->session()->put(self::MARKER_KEY, [
            'user_id' => $user->getKey(),
            'at' => now()->getTimestamp(),
            'method' => $method,
        ]);
    }

    /**
     * Bestätigt die Identität mit einem vorhandenen TOTP- oder Recovery-Code.
     *
     * Fehlversuche werden wie beim normalen Anmeldefaktor pro Konto begrenzt.
     * Bei Erfolg wird der Bestätigungszeitpunkt in der Sitzung gespeichert.
     *
     * @param  Request  $request  Aktuelle Anfrage mit Sitzung.
     * @param  User  $user  Zu bestätigendes Benutzerkonto.
     * @param  string  $code  Code aus der Authenticator-App oder ein Recovery-Code.
     * @return bool True bei gültiger Bestätigung.
     *
     * @throws TooManyRequestsHttpException Bei zu vielen Fehlversuchen.
     */
    public function confirmWithCode(Request $request, User $user, string $code): bool
    {
        if (! $user->hasTwoFactorEnabled()) {
            return false;
        }

        /** @var int|string $userId */
        $userId = $user->getKey();
        $key = 'security-reauth:'.$userId;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw new TooManyRequestsHttpException(60, 'Zu viele Versuche. Bitte später erneut versuchen.');
        }

        try {
            $verification = $user->attemptTwoFactorCode($code);
        } catch (TwoFactorRateLimitedException $exception) {
            RateLimiter::increment($key, 60);

            throw new TooManyRequestsHttpException(
                60,
                'Zu viele Versuche. Bitte später erneut versuchen.',
                $exception,
            );
        }

        if (! $verification->verified) {
            RateLimiter::increment($key, 60);

            return false;
        }

        RateLimiter::clear($key);
        $this->markFresh($request, $user, 'totp');

        return true;
    }

    /**
     * Liefert das konfigurierte Zeitfenster für kürzliche Authentifizierung.
     *
     * @return int Zeitfenster in Minuten.
     */
    private function window(): int
    {
        $configured = config('session.reauthentication_window');

        return is_numeric($configured) ? (int) $configured : 10;
    }
}
