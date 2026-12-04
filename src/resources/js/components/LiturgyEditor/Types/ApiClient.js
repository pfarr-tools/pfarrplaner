/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

/**
 * Korrigiert die Typisierung der global vom PfarrplanerAPI-Mixin bereitgestellten
 * Methode, ohne ihr Laufzeitverhalten zu verändern.
 *
 * @param {unknown} api Die API-Methode aus dem globalen Mixin.
 * @returns {() => import('axios').AxiosInstance} Die API-Methode mit ihrer tatsächlichen Signatur.
 */
export function typedApi(api) {
    return /** @type {() => import('axios').AxiosInstance} */ (api)
}
