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

use App\Models\OAuthClient;

/**
 * Validierte Autorisierungsanfrage für Authorization Code mit PKCE.
 */
final readonly class AuthorizationRequestData
{
    /**
     * Erzeugt die validierten Anfrageparameter.
     *
     * @param  list<string>  $scopes  Angeforderte Lesescopes.
     */
    public function __construct(
        public OAuthClient $client,
        public string $redirectUri,
        public array $scopes,
        public ?string $state,
        public string $codeChallenge,
        public string $codeChallengeMethod,
    ) {}
}
