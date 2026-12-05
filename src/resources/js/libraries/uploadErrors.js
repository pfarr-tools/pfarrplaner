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
 * Übersetzt einen Upload-Fehler in eine verständliche deutsche Meldung.
 *
 * Eine vom Server gelieferte Meldung hat Vorrang. Transportfehler wie
 * „Network Error" werden nicht unverändert an die Benutzeroberfläche
 * durchgereicht, sondern erhalten einen Hinweis zur Ursache und zum
 * erneuten Versuch.
 *
 * @param {unknown} error Fehlerobjekt aus Axios oder einer Upload-Operation.
 * @returns {string} Meldung für die Anzeige in der Upload-Warteschlange.
 */
export function describeUploadError(error) {
    const details =
        /** @type {{
         *   response?: {status?: number, data?: {message?: string}},
         *   code?: string,
         *   message?: string
         * }} */ (error ?? {})

    const serverMessage = details.response?.data?.message
    if (typeof serverMessage === 'string' && serverMessage.trim() !== '') return serverMessage

    const status = details.response?.status
    if (status === 413) return 'Die Datei ist zu groß. Bitte wählen Sie eine kleinere Datei.'
    if (status === 419)
        return 'Die Sitzung ist abgelaufen. Bitte laden Sie die Seite neu und versuchen Sie es erneut.'
    if (status === 422)
        return 'Die Datei konnte nicht geprüft werden. Bitte prüfen Sie Dateiname und Dateityp.'
    if (status !== undefined) return `Der Upload ist fehlgeschlagen (HTTP ${status}).`

    const technicalMessage = typeof details.message === 'string' ? details.message : ''
    const normalizedMessage = technicalMessage.toLowerCase()
    if (
        details.code === 'ERR_NETWORK' ||
        /network|econn|timeout|fetch failed/.test(normalizedMessage)
    ) {
        return 'Die Verbindung zum Server wurde unterbrochen. Bitte prüfen Sie die Verbindung und versuchen Sie es erneut.'
    }
    if (technicalMessage !== '' && !/^request failed/i.test(technicalMessage)) {
        return `Der Upload ist fehlgeschlagen: ${technicalMessage}`
    }

    return 'Der Upload ist fehlgeschlagen. Bitte versuchen Sie es erneut.'
}
