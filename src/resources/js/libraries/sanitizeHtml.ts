/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

import DOMPurify from 'dompurify'

/**
 * Bereinigt HTML aus Rich-Text-Feldern, bevor es im Browser dargestellt wird.
 *
 * @param {string | null | undefined} html - Rohes HTML aus einem Editor oder einer API-Antwort.
 * @returns {string} HTML ohne Skripte, Event-Handler und gefährliche URLs.
 */
export function sanitizeHtml(html: string | null | undefined): string {
    return DOMPurify.sanitize(html ?? '')
}
