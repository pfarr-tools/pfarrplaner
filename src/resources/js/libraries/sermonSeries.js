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

import { serializePlannerDateToBerlinDateString } from '../helpers/plannerDates'

/** Festkreis, der im Titel als „Advent" statt als „Adventszeit" erscheint. */
const ADVENT_SEASON = 'Adventszeit'

/** Festkreis, dessen Titel das Folgejahr ergänzt. */
const CHRISTMAS_SEASON = 'Weihnachtszeit'

/** @type {Record<string, string>} Abweichende Anzeigenamen der Festkreise. */
const SEASON_NAMES = { [ADVENT_SEASON]: 'Advent' }

/**
 * Erzeugt einen Vorschlag für die Predigtreihe aus Festkreis und Datum.
 *
 * Das Jahr entspricht dem Kirchenjahr der liturgischen Daten: Advent und
 * Weihnachtszeit im Dezember gehören zum Folgejahr, im Januar zum laufenden
 * Jahr. Bei der Weihnachtszeit wird das Folgejahr zweistellig angehängt.
 * Ohne Festkreis oder ohne verwertbares Datum bleibt der Vorschlag leer.
 *
 * @param {unknown} liturgicalInfo Liturgische Angaben des Gottesdienstes.
 * @param {unknown} serviceDate Datum des Gottesdienstes (UTC oder Berlin).
 * @returns {string} Vorgeschlagener Name der Predigtreihe.
 */
export function suggestSermonSeries(liturgicalInfo, serviceDate) {
    if (liturgicalInfo === null || typeof liturgicalInfo !== 'object') return ''

    const info = /** @type {Record<string, unknown>} */ (
        Array.isArray(liturgicalInfo) ? liturgicalInfo[0] : liturgicalInfo
    )
    if (!info) return ''

    const feastCircle = info['Festkreis']
    if (typeof feastCircle !== 'string' || feastCircle.trim() === '') return ''

    const berlinDate = serializePlannerDateToBerlinDateString(serviceDate)
    const parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(berlinDate)
    if (parts === null) return ''

    const calendarYear = Number(parts[1])
    const month = Number(parts[2])
    const isAdvent = feastCircle === ADVENT_SEASON
    const isChristmasInDecember = feastCircle === CHRISTMAS_SEASON && month === 12
    const churchYear = isAdvent || isChristmasInDecember ? calendarYear + 1 : calendarYear
    const seasonName = SEASON_NAMES[feastCircle] ?? feastCircle

    if (feastCircle === CHRISTMAS_SEASON) {
        const followingYear = String((churchYear + 1) % 100).padStart(2, '0')

        return `${seasonName} ${churchYear}-${followingYear}`
    }

    return `${seasonName} ${churchYear}`
}
