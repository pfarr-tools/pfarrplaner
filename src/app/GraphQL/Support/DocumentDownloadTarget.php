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

use App\GraphQL\Auth\GraphqlAuthContext;
use App\Models\DocumentArtifact;
use App\Models\GraphqlDocumentDownloadGrant;

/**
 * Erfolgreich eingelöster Downloadkontext für die gestreamte Auslieferung.
 */
final readonly class DocumentDownloadTarget
{
    /**
     * Erzeugt das Einlöseergebnis.
     */
    public function __construct(
        public DocumentArtifact $artifact,
        public GraphqlDocumentDownloadGrant $grant,
        public ?GraphqlAuthContext $auth,
    ) {}
}
