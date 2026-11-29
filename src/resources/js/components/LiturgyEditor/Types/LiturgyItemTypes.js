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

/**
 * Erzeugt einen Abschnitt als Gruppierungselement für Liturgieeinträge.
 */
export function BlockType() {
    this.title = 'Abschnitt'
    this.typeDescription = 'Abschnitt'
    this.type = 'block'
    this.items = []
}

/**
 * Erzeugt einen Liturgieeintrag für freien Text.
 */
export function FreetextType() {
    this.title = 'Freier Text'
    this.typeDescription = 'Freitext'
    this.type = 'freetext'
    this.description = ''
}

/**
 * Erzeugt einen Liturgieeintrag für ein Psalmgebet.
 */
export function PsalmType() {
    this.title = 'Psalmgebet'
    this.typeDescription = 'Psalmgebet'
    this.type = 'psalm'
}

/**
 * Erzeugt einen Liturgieeintrag für eine Schriftlesung.
 */
export function ReadingType() {
    this.title = 'Schriftlesung'
    this.typeDescription = 'Schriftlesung'
    this.type = 'reading'
}

/**
 * Erzeugt einen Liturgieeintrag für ein Lied.
 */
export function SongType() {
    this.title = 'Lied'
    this.typeDescription = 'Lied'
    this.type = 'song'
}

/**
 * Erzeugt einen Liturgieeintrag für eine Predigt.
 */
export function SermonType() {
    this.title = 'Predigt'
    this.typeDescription = 'Predigt'
    this.type = 'sermon'
}
