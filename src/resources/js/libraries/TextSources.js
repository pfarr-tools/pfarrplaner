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

import { romanize } from '@pfarr.tools/romanize'

/**
 * Liturgical text entry with its Bible reference.
 * @typedef {{ Bibelstelle?: string }} LiturgicalText
 */

/**
 * Service relations consumed when collecting text sources.
 * @typedef {Object} TextSourceService
 * @property {Record<string, unknown>} [liturgicalInfo] Liturgical information of the service.
 * @property {Array<{text?: string|null, candidate_name?: string|null}>} [baptisms] Baptism entries.
 * @property {Array<{text?: string|null, buried_name?: string|null, confirmation_text?: string|null, wedding_text?: string|null}>} [funerals] Funeral entries.
 * @property {Array<{text?: string|null, spouse1_name?: string|null, spouse2_name?: string|null}>} [weddings] Wedding entries.
 */

/**
 * Collect the Bible references of a service for liturgical text editors.
 *
 * @param {unknown} service Service with liturgical information and rite entries.
 * @returns {Record<string, string>} Text sources by placeholder name.
 */
export function getTextSources(service) {
    /** @type {Record<string, string>} */
    const textSources = {}
    const data = /** @type {TextSourceService} */ (/** @type {unknown} */ (service ?? {}))
    const liturgicalInfo = data.liturgicalInfo

    if (liturgicalInfo && liturgicalInfo['Bezeichnung'] !== undefined) {
        ;['Predigt', 'Wochenspruch', 'Psalm'].forEach((key) => {
            if (liturgicalInfo['key'] !== undefined) {
                const entry = /** @type {LiturgicalText|undefined} */ (liturgicalInfo[key])
                if (typeof entry?.Bibelstelle === 'string') textSources[key] = entry.Bibelstelle
            }
        })

        const perikopen = /** @type {Record<string, LiturgicalText>|undefined} */ (
            liturgicalInfo['Perikopen']
        )
        if (perikopen) {
            for (const key in perikopen) {
                const bibelstelle = perikopen[key]?.Bibelstelle
                if (typeof bibelstelle !== 'string') continue
                const numericKey = Number(key)
                textSources[Number.isNaN(numericKey) ? key : romanize(numericKey)] = bibelstelle
            }
        }
    }

    data.baptisms?.forEach((baptism) => {
        if (baptism.text) textSources['Taufspruch ' + baptism.candidate_name] = baptism.text
    })
    data.funerals?.forEach((funeral) => {
        if (funeral.text) textSources['Beerdigungstext ' + funeral.buried_name] = funeral.text
        if (funeral.confirmation_text)
            textSources['Denkspruch ' + funeral.buried_name] = funeral.confirmation_text
        if (funeral.wedding_text)
            textSources['Trauspruch ' + funeral.buried_name] = funeral.wedding_text
    })
    data.weddings?.forEach((wedding) => {
        if (wedding.text)
            textSources['Trauspruch ' + wedding.spouse1_name + ' & ' + wedding.spouse2_name] =
                wedding.text
    })
    return textSources
}
