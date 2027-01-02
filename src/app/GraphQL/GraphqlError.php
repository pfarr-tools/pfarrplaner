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

namespace App\GraphQL;

use GraphQL\Error\ClientAware;
use GraphQL\Error\ProvidesExtensions;
use RuntimeException;
use Throwable;

/**
 * Sichere, versionierte API-Ausnahme mit stabilem Fehlercode in `extensions.code`.
 */
final class GraphqlError extends RuntimeException implements ClientAware, ProvidesExtensions
{
    public const CODE_UNAUTHENTICATED = 'UNAUTHENTICATED';

    public const CODE_FORBIDDEN = 'FORBIDDEN';

    public const CODE_NOT_FOUND = 'NOT_FOUND';

    public const CODE_INVALID_ARGUMENT = 'INVALID_ARGUMENT';

    public const CODE_QUERY_LIMIT_EXCEEDED = 'QUERY_LIMIT_EXCEEDED';

    public const CODE_QUERY_TIMEOUT = 'QUERY_TIMEOUT';

    public const CODE_RATE_LIMITED = 'RATE_LIMITED';

    public const CODE_PAYLOAD_TOO_LARGE = 'PAYLOAD_TOO_LARGE';

    public const CODE_INTERNAL_ERROR = 'INTERNAL_ERROR';

    /**
     * Erzeugt eine sicher formatierbare API-Ausnahme.
     *
     * @param  string  $errorCode  Stabiler Fehlercode in `extensions.code`.
     * @param  string  $message  Für Clients bestimmte, nicht vertrauliche Meldung.
     * @param  array<string, mixed>  $extraExtensions  Weitere nicht vertrauliche Erweiterungen.
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        private readonly array $extraExtensions = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Markiert die Meldung als bewusst für API-Clients freigegeben.
     */
    public function isClientSafe(): bool
    {
        return true;
    }

    /**
     * Liefert den stabilen Fehlercode und optionale Zusatzinformationen.
     *
     * @return array<string, mixed>
     */
    public function getExtensions(): array
    {
        return array_merge(['code' => $this->errorCode], $this->extraExtensions);
    }

    /**
     * Fehlende oder ungültige Authentifizierung.
     */
    public static function unauthenticated(): self
    {
        return new self(self::CODE_UNAUTHENTICATED, 'Nicht authentifiziert.');
    }

    /**
     * Fehlende Scope- oder Objektberechtigung.
     */
    public static function forbidden(string $message = 'Für diese Abfrage fehlt die Berechtigung.', ?Throwable $previous = null): self
    {
        return new self(self::CODE_FORBIDDEN, $message, [], $previous);
    }

    /**
     * Nicht sichtbares oder unbekanntes Objekt.
     */
    public static function notFound(): self
    {
        return new self(self::CODE_NOT_FOUND, 'Objekt nicht gefunden.');
    }

    /**
     * Ungültige Eingabe oder unzulässiger Filter.
     */
    public static function invalidArgument(string $message, ?Throwable $previous = null): self
    {
        return new self(self::CODE_INVALID_ARGUMENT, $message, [], $previous);
    }

    /**
     * Überschreitung eines Ressourcen- oder Komplexitätslimits.
     */
    public static function queryLimitExceeded(string $message, string $code = self::CODE_QUERY_LIMIT_EXCEEDED): self
    {
        return new self($code, $message);
    }

    /**
     * Überschreitung der maximalen Ausführungszeit.
     */
    public static function queryTimeout(): self
    {
        return new self(self::CODE_QUERY_TIMEOUT, 'Die Abfrage wurde wegen der Ausführungszeitgrenze abgebrochen.');
    }

    /**
     * Überschreitung des kostenbasierten Ratenlimits.
     */
    public static function rateLimited(int $retryAfterSeconds): self
    {
        return new self(self::CODE_RATE_LIMITED, 'Zu viele Abfragen. Bitte später erneut versuchen.', [
            'retryAfter' => $retryAfterSeconds,
        ]);
    }
}
