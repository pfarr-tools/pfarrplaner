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
 * Typen der virtuellen CalDAV-Ressourcen.
 */
enum DavResourceType: string
{
    case ROOT = 'root';
    case PRINCIPAL = 'principal';
    case CALENDAR_HOME = 'calendar-home';
    case CALENDAR = 'calendar';
    case OBJECT = 'object';
}
