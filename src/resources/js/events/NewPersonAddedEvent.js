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
 * Person, die in einer PeopleSelect-Instanz neu angelegt oder aktiviert wurde.
 *
 * @typedef {{ id: number|string, name: string, [key: string]: unknown }} AddedPerson
 */

/**
 * Ereignis über eine neue Person für alle PeopleSelect-Instanzen.
 */
export class NewPersonAddedEvent {
    /**
     * Speichert Ursprung und Person, damit andere Auswahlfelder sie übernehmen können.
     *
     * @param {string} origin Kennung der auslösenden Komponente.
     * @param {AddedPerson} person Neu angelegte oder aktivierte Person.
     */
    constructor(origin, person) {
        this.origin = origin
        this.person = person
    }
}
