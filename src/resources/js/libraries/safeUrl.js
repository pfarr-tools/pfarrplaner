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
 * Gibt eine URL nur zurück, wenn sie ein erlaubtes Schema verwendet.
 *
 * Für Linkziele in der Oberfläche sind ausschließlich absolute http(s)-URLs
 * zulässig. Protokollrelative und relative URLs sowie ausführbare Schemas wie
 * javascript:, data: oder vbscript: werden verworfen.
 *
 * @param {string | null | undefined} url Zu prüfendes Linkziel.
 * @returns {string | undefined} Erlaubte URL oder undefined.
 */
export function safeUrl(url) {
    if (typeof url !== 'string' || url === '') return undefined
    for (const character of url) {
        const code = character.charCodeAt(0)
        if (code <= 0x20 || code === 0x7f || character === '\\') return undefined
    }

    try {
        const parsed = new URL(url)
        if (!['http:', 'https:'].includes(parsed.protocol)) return undefined
        if (parsed.hostname === '' || parsed.username !== '' || parsed.password !== '') {
            return undefined
        }
        return url
    } catch {
        return undefined
    }
}
