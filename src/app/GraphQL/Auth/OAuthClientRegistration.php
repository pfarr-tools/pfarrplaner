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
 * Ergebnis einer Clientregistrierung oder Secret-Rotation.
 *
 * Der Klartext des Seals ist ausschließlich hier einmalig verfügbar und wird
 * nie gespeichert oder protokolliert.
 */
final readonly class OAuthClientRegistration
{
    /**
     * Erzeugt das Registrierungsergebnis.
     */
    public function __construct(
        public OAuthClient $client,
        public ?string $plainSecret,
    ) {}
}
