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

namespace App\GraphQL\Support;

use Carbon\CarbonInterface;

/**
 * Ausgegebene, kurzlebige Download-URL eines Dokumentartefakts.
 */
final readonly class DocumentDownloadUrl
{
    /**
     * Erzeugt die Download-URL.
     */
    public function __construct(
        public string $url,
        public CarbonInterface $expiresAt,
    ) {}
}
