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
use App\Support\LoggingValueNormalizer;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stringable;

/**
 * Protokolliert sicherheitsrelevante Ereignisse über eine feste Ereigniskatalog.
 *
 * Es werden ausschließlich vordefinierte Codes, Ergebnisse und Gründe sowie
 * pseudonyme Verweise auf Akteur, Ziel und Quelle geschrieben. E-Mail-Adressen,
 * Namen, Tokens, Codes, Roh-IP-Adressen und übernommene Anfragetexte werden
 * bewusst nicht protokolliert.
 */
final class SecurityEventLogger
{
    public const EVENT_LOGIN_SUCCESS = 'auth.login.success';

    public const EVENT_LOGIN_FAILURE = 'auth.login.failure';

    public const EVENT_LOGOUT = 'auth.logout';

    public const EVENT_ADMIN_RECOVERY = 'auth.admin.recovery';

    public const EVENT_CONTROL_RATE_LIMIT = 'control.rate_limit';

    public const EVENT_CONTROL_VALIDATION = 'control.validation';

    public const EVENT_CONTROL_AUTHORIZATION = 'control.authorization';

    public const EVENT_CONTROL_BUSINESS_LOGIC = 'control.business_logic';

    public const EVENT_OAUTH_CLIENT_REGISTERED = 'oauth.client.registered';

    public const EVENT_OAUTH_CLIENT_UPDATED = 'oauth.client.updated';

    public const EVENT_OAUTH_TOKEN_ISSUED = 'oauth.token.issued';

    public const EVENT_OAUTH_TOKEN_REVOKED = 'oauth.token.revoked';

    public const EVENT_OAUTH_AUTHORIZATION_FAILED = 'oauth.authorization.failure';

    public const EVENT_GRAPHQL_QUERY_EXECUTED = 'api.graphql.query.executed';

    public const EVENT_GRAPHQL_QUERY_REJECTED = 'api.graphql.query.rejected';

    public const EVENT_GRAPHQL_AUTH_FAILED = 'api.graphql.auth.failure';

    public const EVENT_GRAPHQL_DOWNLOAD_ISSUED = 'api.graphql.download.issued';

    public const EVENT_GRAPHQL_DOWNLOAD_REDEEMED = 'api.graphql.download.redeemed';

    public const EVENT_GRAPHQL_DOWNLOAD_REJECTED = 'api.graphql.download.rejected';

    public const MECHANISM_OAUTH = 'oauth';

    public const MECHANISM_PERSONAL_TOKEN = 'personal_token';

    public const MECHANISM_SIGNED_LINK = 'signed_link';

    public const MECHANISM_PASSKEY = 'passkey';

    public const MECHANISM_EMAIL_LINK = 'email_link';

    public const MECHANISM_TOTP = 'totp';

    public const MECHANISM_ADMIN_LINK = 'admin_link';

    public const MECHANISM_DEMO = 'demo';

    public const MECHANISM_SESSION = 'session';

    public const MECHANISM_UNKNOWN = 'unknown';

    public const OUTCOME_SUCCESS = 'success';

    public const OUTCOME_FAILURE = 'failure';

    public const OUTCOME_BLOCKED = 'blocked';

    public const REASON_INVALID_CREDENTIALS = 'invalid_credentials';

    public const REASON_VERIFICATION_FAILED = 'verification_failed';

    public const REASON_LINK_REJECTED = 'link_rejected';

    public const REASON_CODE_REJECTED = 'code_rejected';

    public const REASON_RATE_LIMITED = 'rate_limited';

    public const REASON_VALIDATION_FAILED = 'validation_failed';

    public const REASON_AUTHORIZATION_DENIED = 'authorization_denied';

    public const REASON_BUSINESS_RULE = 'business_rule_violated';

    /**
     * Schreibt ein normalisiertes Sicherheitsereignis in den Standard-Log-Stack.
     *
     * @param  string  $event  Ereigniscode aus dem festen Katalog
     * @param  string  $outcome  Ergebnis aus `success`, `failure` oder `blocked`
     * @param  array<string, mixed>  $context  Erlaubte, bereits vorbereitete Kontextfelder
     */
    public function log(string $event, string $outcome, array $context = []): void
    {
        /** @var array<string, mixed> $record */
        $record = [
            'event' => $event,
            'outcome' => $outcome,
            'actor_ref' => $context['actor_ref'] ?? null,
            'client_ref' => $context['client_ref'] ?? null,
            'target_ref' => $context['target_ref'] ?? null,
            'mechanism' => $context['mechanism'] ?? self::MECHANISM_UNKNOWN,
            'reason' => $context['reason'] ?? null,
            'route' => $context['route'] ?? null,
            'status' => $context['status'] ?? null,
            'source_ref' => $context['source_ref'] ?? null,
        ];

        /** @var array<string, mixed> $normalized */
        $normalized = LoggingValueNormalizer::normalize($record);
        $fields = array_filter($normalized, static fn (mixed $value): bool => $value !== null);
        $level = $outcome === self::OUTCOME_SUCCESS ? 'info' : 'warning';

        Log::log($level, $event, $fields);
    }

    /**
     * Protokolliert eine erfolgreiche Anmeldung mit pseudonymem Akteursverweis.
     *
     * @param  Authenticatable  $user  Angemeldetes Konto
     * @param  string  $mechanism  Anmeldeverfahren aus dem festen Katalog
     * @param  Request|null  $request  Auslösende Anfrage für Route und Quellverweis
     */
    public function authenticationSucceeded(
        Authenticatable $user,
        string $mechanism,
        ?Request $request = null,
    ): void {
        $this->log(self::EVENT_LOGIN_SUCCESS, self::OUTCOME_SUCCESS, [
            'actor_ref' => $this->reference('actor', $this->identifierText($user->getAuthIdentifier())),
            'mechanism' => $mechanism,
            'route' => $this->route($request),
            'source_ref' => $this->sourceReference($request),
        ]);
    }

    /**
     * Protokolliert eine fehlgeschlagene Anmeldung ohne übernommene Zugangsdaten.
     *
     * @param  string  $mechanism  Anmeldeverfahren aus dem festen Katalog
     * @param  string  $reason  Grund aus dem festen Katalog
     * @param  Request|null  $request  Auslösende Anfrage für Route und Quellverweis
     * @param  Authenticatable|null  $user  optionales Konto, gegen das der Versuch lief
     */
    public function authenticationFailed(
        string $mechanism,
        string $reason,
        ?Request $request = null,
        ?Authenticatable $user = null,
    ): void {
        $this->log(self::EVENT_LOGIN_FAILURE, self::OUTCOME_FAILURE, [
            'actor_ref' => $user instanceof Authenticatable
                ? $this->reference('actor', $this->identifierText($user->getAuthIdentifier()))
                : null,
            'mechanism' => $mechanism,
            'reason' => $reason,
            'route' => $this->route($request),
            'source_ref' => $this->sourceReference($request),
        ]);
    }

    /**
     * Protokolliert eine Abmeldung des aktuellen Kontos.
     *
     * @param  Authenticatable  $user  Abgemeldetes Konto
     * @param  Request|null  $request  Auslösende Anfrage für Route und Quellverweis
     */
    public function logout(Authenticatable $user, ?Request $request = null): void
    {
        $this->log(self::EVENT_LOGOUT, self::OUTCOME_SUCCESS, [
            'actor_ref' => $this->reference('actor', $this->identifierText($user->getAuthIdentifier())),
            'mechanism' => self::MECHANISM_SESSION,
            'route' => $this->route($request),
            'source_ref' => $this->sourceReference($request),
        ]);
    }

    /**
     * Protokolliert eine blockierte Sicherheitskontrolle aus einer HTTP-Antwort.
     *
     * @param  array{event: string, outcome: string, reason: string, mechanism: string}  $descriptor  Ereignisbeschreibung aus der Antwortzuordnung
     * @param  Request  $request  Anfrage, die die Kontrolle ausgelöst hat
     * @param  int  $status  HTTP-Status der Antwort
     */
    public function recordResponse(array $descriptor, Request $request, int $status): void
    {
        $user = $request->user();

        $this->log($descriptor['event'], $descriptor['outcome'], [
            'actor_ref' => $user instanceof Authenticatable
                ? $this->reference('actor', $this->identifierText($user->getAuthIdentifier()))
                : null,
            'mechanism' => $descriptor['mechanism'],
            'reason' => $descriptor['reason'],
            'route' => $this->route($request),
            'status' => $status,
            'source_ref' => $this->sourceReference($request),
        ]);
    }

    /**
     * Protokolliert eine administrative Wiederherstellung eines Faktors.
     *
     * @param  Request  $request  Anfrage an `user.two-factor.recover` inklusive Zielkonto
     */
    public function adminRecovery(Request $request): void
    {
        $actor = $request->user();
        $target = $this->routeParameter($request, 'user');
        $succeeded = $request->session()->get('type') === 'success';

        $this->log(self::EVENT_ADMIN_RECOVERY, $succeeded ? self::OUTCOME_SUCCESS : self::OUTCOME_FAILURE, [
            'actor_ref' => $actor instanceof Authenticatable
                ? $this->reference('actor', $this->identifierText($actor->getAuthIdentifier()))
                : null,
            'target_ref' => $target instanceof User
                ? $this->reference('target', $this->identifierText($target->getAuthIdentifier()))
                : null,
            'mechanism' => self::MECHANISM_ADMIN_LINK,
            'reason' => $succeeded ? null : self::REASON_VALIDATION_FAILED,
            'route' => $this->route($request),
            'source_ref' => $this->sourceReference($request),
        ]);
    }

    /**
     * Liest einen Routenparameter nur aus einer tatsächlich gebundenen Route.
     *
     * Ein `RequestHandled`-Ereignis kann auch eine benannte, aber nicht gebundene
     * Route enthalten; der Zugriff auf ihre Parameter wirft sonst eine
     * LogicException. Ohne Bindung bleibt der Zielverweis leer, anstatt die
     * Protokollierung des Sicherheitsereignisses abzubrechen.
     *
     * @param  Request  $request  Anfrage mit optional gebundener Route
     * @param  string  $name  Name des gewünschten Routenparameters
     * @return mixed Gebundener Parameterwert oder null ohne Routebindung
     */
    private function routeParameter(Request $request, string $name): mixed
    {
        $route = $request->route();

        if ($route === null || ! $route->hasParameters()) {
            return null;
        }

        return $route->parameter($name);
    }

    /**
     * Bildet einen pseudonymen Verweis für Auditkontexte außerhalb der Basisereignisse.
     *
     * @param  string  $purpose  Zweck des Verweises zur Vermeidung von Kreuzvergleichen.
     * @param  string  $value  Zu schützender Bezeichner oder Quellwert.
     * @return string|null Verweis ohne den ursprünglichen Wert.
     */
    public function pseudonymousReference(string $purpose, string $value): ?string
    {
        return $this->reference($purpose, $value);
    }

    /**
     * Bildet einen pseudonymen, über Ereignisse hinweg stabilen Verweis.
     *
     * @param  string  $purpose  Zweck des Verweises zur Vermeidung von Kreuzvergleichen
     * @param  string  $value  Zu schützender Bezeichner oder Quellwert
     * @return string|null Verweis ohne den ursprünglichen Wert
     */
    private function reference(string $purpose, string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        /** @var string|null $appKey */
        $appKey = config('app.key');

        return substr(hash_hmac('sha256', $purpose.':'.$value, is_string($appKey) ? $appKey : ''), 0, 16);
    }

    /**
     * Überführt einen Authentifizierungsbezeichner in einen für das Hashing geeigneten Text.
     *
     * Zugelassen sind skalare Werte und Stringable-Objekte; alle anderen Typen
     * ergeben einen leeren Text. Der Wert wird ausschließlich an `reference()`
     * übergeben und dort pseudonymisiert, niemals direkt protokolliert.
     *
     * @param  mixed  $identifier  Bezeichner aus `Authenticatable::getAuthIdentifier()`.
     * @return string Hashbarer Text ohne personenbezogene Zusatzdaten.
     */
    private function identifierText(mixed $identifier): string
    {
        if (is_string($identifier)) {
            return $identifier;
        }

        if (is_int($identifier) || is_float($identifier)) {
            return (string) $identifier;
        }

        if (is_bool($identifier)) {
            return $identifier ? '1' : '';
        }

        if ($identifier instanceof Stringable) {
            return $identifier->__toString();
        }

        return '';
    }

    /**
     * Bildet einen pseudonymen Quellverweis aus der IP-Adresse der Anfrage.
     *
     * @param  Request|null  $request  Anfrage mit optionaler Quelladresse
     * @return string|null Pseudonymer Quellverweis ohne Roh-IP-Adresse
     */
    private function sourceReference(?Request $request): ?string
    {
        if ($request === null) {
            return null;
        }

        $ip = $request->ip();

        return $this->reference('source', is_string($ip) ? $ip : '');
    }

    /**
     * Liefert den routennamen, sofern die Anfrage über eine benannte Route läuft.
     *
     * @param  Request|null  $request  Anfrage mit optionaler Route
     * @return string|null Normalisierter Routenname
     */
    private function route(?Request $request): ?string
    {
        if ($request === null) {
            return null;
        }

        $name = $request->route()?->getName();
        if (! is_string($name) || $name === '') {
            return null;
        }

        return LoggingValueNormalizer::normalizeString($name);
    }
}
