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

namespace App\CalDAV\Enums;

/**
 * Unterstützte REPORT-Typen.
 */
enum DavReportType: string
{
    case CALENDAR_QUERY = 'calendar-query';
    case CALENDAR_MULTIGET = 'calendar-multiget';
    case SYNC_COLLECTION = 'sync-collection';
}
