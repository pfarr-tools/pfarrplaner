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

namespace App\GraphQL\Auth;

use RuntimeException;

/**
 * OAuth-2.0-Fehler mit standardisiertem Fehlercode und optionalem Redirect-Kontext.
 */
final class OAuthError extends RuntimeException
{
    public const INVALID_REQUEST = 'invalid_request';

    public const INVALID_CLIENT = 'invalid_client';

    public const INVALID_GRANT = 'invalid_grant';

    public const UNAUTHORIZED_CLIENT = 'unauthorized_client';

    public const UNSUPPORTED_GRANT_TYPE = 'unsupported_grant_type';

    public const INVALID_SCOPE = 'invalid_scope';

    public const ACCESS_DENIED = 'access_denied';

    /**
     * Erzeugt einen OAuth-Fehler.
     *
     * @param  string  $error  Standardisierter OAuth-Fehlercode.
     * @param  int  $httpStatus  HTTP-Status der Antwort.
     * @param  string|null  $redirectUri  Validierte Redirect-URI bei Autorisierungsfehlern.
     * @param  string|null  $state  Unveränderter Client-State für Redirects.
     * @param  string|null  $auditReason  Optionaler stabiler Auditgrund ohne Geheimnisse.
     */
    public function __construct(
        public readonly string $error,
        string $description,
        public readonly int $httpStatus = 400,
        public readonly ?string $redirectUri = null,
        public readonly ?string $state = null,
        public readonly ?string $auditReason = null,
    ) {
        parent::__construct($description);
    }

    /**
     * Liefert die OAuth-Fehlerantwort ohne interne Details.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'error' => $this->error,
            'error_description' => $this->getMessage(),
        ];
    }
}
