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

use App\CalDAV\Enums\DavReportType;
use App\CalDAV\Enums\PropfindMode;

/**
 * Geparste REPORT-Anfrage.
 */
final readonly class ReportRequest
{
    /**
     * @param  list<DavPropertyName>  $properties  Angeforderte Eigenschaften.
     * @param  list<string>  $hrefs  Angeforderte Ressourcen-URIs bei Multiget.
     * @param  PropfindMode  $mode  Auswahlmodus der angeforderten Eigenschaften.
     * @param  int|null  $limit  Optionale Ergebnisbegrenzung des Reports.
     */
    public function __construct(
        public DavReportType $type,
        public array $properties,
        public array $hrefs = [],
        public ?string $syncToken = null,
        public ?DavCalendarFilter $filter = null,
        public PropfindMode $mode = PropfindMode::PROPS,
        public ?int $limit = null,
    ) {}
}
