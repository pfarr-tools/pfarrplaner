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

namespace App\CalDAV\Data;

use App\CalDAV\Enums\PropfindMode;

/**
 * Geparste PROPFIND-Anfrage.
 */
final readonly class PropfindRequest
{
    /**
     * @param  list<DavPropertyName>  $properties  Angeforderte Eigenschaften.
     */
    public function __construct(
        public PropfindMode $mode,
        public array $properties = [],
    ) {}
}
