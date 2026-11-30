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
 * Base class providing pronoun replacements for liturgical text templates.
 */
export class AbstractPronounSet {
    /** @type {Record<string, string>} */
    data = {}

    /**
     * Build a replacement map with placeholders scoped to one person.
     *
     * @param {string} prefix Placeholder prefix, e.g. "trauung:person1".
     * @returns {Record<string, string>} Placeholder to replacement mapping.
     */
    replacementSet(prefix) {
        /** @type {Record<string, string>} */
        const dataset = {}
        for (const key in this.data) {
            const value = this.data[key] ?? ''
            dataset[prefix + ':' + key] = value
            if (key.charAt(0) === key.charAt(0).toLowerCase()) {
                const key2 = key.charAt(0).toUpperCase() + key.slice(1)
                dataset[prefix + ':' + key2] = value.charAt(0).toUpperCase() + value.slice(1)
            }
        }
        return dataset
    }
}
