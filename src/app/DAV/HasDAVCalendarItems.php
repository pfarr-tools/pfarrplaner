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
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace App\DAV;

/**
 * Vertrag für Modelle, die ihre Termine als CalDAV-Kalendereinträge bereitstellen.
 *
 * Implementierungen liefern entweder alle Einträge eines Kalenders einschließlich optionaler
 * Zusatztermine oder genau einen Eintrag für einen bestimmten Eintragstyp.
 */
interface HasDAVCalendarItems
{
    /**
     * Get all calendar items related to this service for CalDAV
     *
     * @param  bool  $includeAlternate  Include alternate calendar items
     * @param  bool  $includeRiteAnniversaries  Include one-year anniversary for rites
     * @return DAVCalendarItem[]
     */
    public function getCalendarItems(bool $includeAlternate, bool $includeRiteAnniversaries): array;

    /**
     * Get a single calendar item related to this service for CalDAV
     */
    public function getCalendarItem(string $itemType): DAVCalendarItem;
}
