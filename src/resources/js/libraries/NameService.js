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
 * Splits a display name into given and family name for liturgical texts.
 */
export class NameService {
    first = ''
    last = ''
    name = ''

    /** @type {string[]} */
    split = []

    /**
     * Create a name service from a stored display name.
     *
     * @param {string|null|undefined} myName Display name, optionally "Last, First".
     * @param {string|null} [spokenName] Alternative given name used in spoken texts.
     */
    constructor(myName, spokenName = null) {
        const fullName = myName || ''
        if (fullName.includes(',')) {
            const t = fullName.split(',')
            this.first = t[1]?.trim() ?? ''
            this.last = t[0]?.trim() ?? ''
        } else {
            const t = fullName.split(' ')
            this.last = t.splice(t.length - 1).join(' ')
            this.first = t.join(' ')
        }
        if (spokenName) this.first = spokenName
        this.name = this.first + ' ' + this.last
        this.split = [this.last, this.first]
        return this
    }
}
