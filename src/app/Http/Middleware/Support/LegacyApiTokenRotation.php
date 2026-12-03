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

namespace App\Http\Middleware\Support;

use App\Models\People\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Verwaltet den Übergang vom statischen Legacy-`api_token` zu rotierbaren
 * persönlichen Sanctum-Tokens.
 *
 * Der erste Bearer-Header-Login mit einer Legacy-Zugangsdaten erzeugt ein
 * persönliches Sanctum-Token. Dessen `created_at` dient als persistenter
 * Nachweis der Rotation; nach Ablauf der konfigurierten Gnadenfrist wird die
 * Legacy-Zugangsdaten dauerhaft abgelehnt. Ein Query-Parameter wird bewusst
 * nicht ausgewertet, weil er in Logs und Browserhistorie landen kann.
 */
class LegacyApiTokenRotation
{
    /** Request-Attribut für den über den Legacy-Guard authentifizierten Nutzer. */
    public const LEGACY_USER_ATTRIBUTE = 'legacy_api_token_user_id';

    /** Gnadenfrist, wenn die Konfiguration fehlt oder ungültig ist. */
    private const DEFAULT_GRACE_MINUTES = 10080;

    /** Standard-Antwortheader für das einmalig ausgegebene Token. */
    private const DEFAULT_HEADER = 'X-Rotated-Api-Token';

    /** Standardname des persönlichen Tokens, wie im Tokenbereich verwendet. */
    private const DEFAULT_TOKEN_NAME = 'API-Token';

    /**
     * Gibt an, ob die automatische Rotation aktiviert ist.
     *
     * @return bool Wahr, wenn die Rotation konfiguriert aktiviert ist.
     */
    public static function enabled(): bool
    {
        return config('auth.api_token_rotation.enabled') === true;
    }

    /**
     * Liefert den Header, in dem das neue Token einmalig zurückgegeben wird.
     *
     * @return string Konfigurierter Header-Name.
     */
    public static function header(): string
    {
        $header = config('auth.api_token_rotation.header');

        return is_string($header) && $header !== '' ? $header : self::DEFAULT_HEADER;
    }

    /**
     * Liefert den Namen des bei der Rotation erzeugten persönlichen Tokens.
     *
     * @return string Konfigurierter Tokenname.
     */
    public static function tokenName(): string
    {
        $name = config('auth.api_token_rotation.token_name');

        return is_string($name) && $name !== '' ? $name : self::DEFAULT_TOKEN_NAME;
    }

    /**
     * Liefert die Gnadenfrist in Minuten nach einer Rotation.
     *
     * @return int Gnadenfrist, mindestens null Minuten.
     */
    public static function graceMinutes(): int
    {
        $minutes = config('auth.api_token_rotation.grace_minutes');

        return is_numeric($minutes) ? max(0, (int) $minutes) : self::DEFAULT_GRACE_MINUTES;
    }

    /**
     * Prüft, ob ein Nutzer noch eine Legacy-Zugangsdaten besitzt.
     *
     * @param  User  $user  Zu prüfendes Benutzerkonto.
     * @return bool Wahr, wenn `api_token` einen nichtleeren Wert enthält.
     */
    public static function legacyCredentialPresent(User $user): bool
    {
        $token = $user->api_token;

        return is_string($token) && $token !== '';
    }

    /**
     * Prüft, ob eine vorgelegte Zugangsdaten dem Legacy-Feld des Kontos entspricht.
     *
     * @param  User  $user  Zu prüfendes Benutzerkonto.
     * @param  string  $token  Vorgelegter Bearer- beziehungsweise Basic-Wert.
     * @return bool Wahr, wenn der Wert als gespeicherter oder gehashter Legacy-Token gilt.
     */
    public static function matchesLegacyCredential(User $user, string $token): bool
    {
        $stored = $user->api_token;
        if (! is_string($stored) || $stored === '') {
            return false;
        }

        return hash_equals($stored, $token) || hash_equals($stored, hash('sha256', $token));
    }

    /**
     * Findet das bei der Rotation ausgestellte persönliche Token des Kontos.
     *
     * @param  User  $user  Zu prüfendes Benutzerkonto.
     * @return PersonalAccessToken|null Rotiertes Token oder null.
     */
    public static function rotatedToken(User $user): ?PersonalAccessToken
    {
        $token = $user->tokens()
            ->where('name', self::tokenName())
            ->latest()
            ->first();

        return $token instanceof PersonalAccessToken ? $token : null;
    }

    /**
     * Prüft, ob die Legacy-Zugangsdaten nach einer Rotation abgelehnt werden muss.
     *
     * @param  User  $user  Zu prüfendes Benutzerkonto.
     * @return bool Wahr, wenn die Gnadenfrist abgelaufen ist.
     */
    public static function isRevoked(User $user): bool
    {
        if (! self::legacyCredentialPresent($user)) {
            return false;
        }

        $rotatedToken = self::rotatedToken($user);
        $createdAt = $rotatedToken?->created_at;

        if (! $createdAt instanceof CarbonInterface) {
            return false;
        }

        return $createdAt->lessThanOrEqualTo(now()->subMinutes(self::graceMinutes()));
    }

    /**
     * Stellt das persönliche Token für einen einmaligen Legacy-Header-Login aus.
     *
     * Bereits rotierte Konten erhalten kein zweites Token. Die Ausgabe erfolgt
     * in einer Transaktion, damit ein vorheriges Token gleichen Namens nicht
     * parallel gültig bleibt.
     *
     * @param  User  $user  Authentifiziertes Benutzerkonto.
     * @return string|null Neuer Klartext-Token oder null bei bestehender Rotation.
     */
    public static function rotate(User $user): ?string
    {
        if (! self::enabled() || self::rotatedToken($user) !== null) {
            return null;
        }

        return DB::transaction(function () use ($user): string {
            $user->tokens()->where('name', self::tokenName())->delete();

            return $user->createToken(self::tokenName())->plainTextToken;
        });
    }
}
