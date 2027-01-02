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

/**
 * OAuth-2.0-Tokenantwort mit kurzlebigen Access- und optionalen Refresh-Tokens.
 */
final readonly class OAuthTokenResponse
{
    /**
     * Erzeugt die Tokenantwort.
     *
     * @param  list<string>  $scopes  Ausgegebene Lesescopes.
     */
    public function __construct(
        public string $accessToken,
        public int $expiresIn,
        public ?string $refreshToken,
        public array $scopes,
    ) {}

    /**
     * Liefert die RFC-6749-konforme JSON-Struktur.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $result = [
            'access_token' => $this->accessToken,
            'token_type' => 'Bearer',
            'expires_in' => $this->expiresIn,
            'scope' => implode(' ', $this->scopes),
        ];
        if ($this->refreshToken !== null) {
            $result['refresh_token'] = $this->refreshToken;
        }

        return $result;
    }
}
