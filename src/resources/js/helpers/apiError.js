/**
 * Typisierte Auswertung von API- und Inertia-Fehlern.
 */

import { isRecord } from './apiTransport.js'

/**
 * Liefert die Feldmeldungen einer Laravel-Validierungsantwort.
 *
 * @param {unknown} error Aufgefangener Axios- oder Netzwerkfehler.
 * @returns {Record<string, string[]>} Validierungsfehler je Feld.
 */
export function getApiValidationErrors(error) {
    if (!isRecord(error)) return {}
    const response = isRecord(error['response']) ? error['response'] : null
    const data = response && isRecord(response['data']) ? response['data'] : null
    const errors = data && isRecord(data['errors']) ? data['errors'] : null
    if (!errors) return {}

    /** @type {Record<string, string[]>} */
    const normalized = {}
    for (const [field, messages] of Object.entries(errors)) {
        if (Array.isArray(messages)) {
            normalized[field] = messages.filter((message) => typeof message === 'string')
        } else if (typeof messages === 'string') {
            normalized[field] = [messages]
        }
    }

    return normalized
}

/**
 * Liest eine lesbare Fehlermeldung aus einer API-Antwort oder einem Fallback.
 *
 * @param {unknown} error Aufgefangener Fehler.
 * @param {string} fallback Fallback-Text ohne API-Meldung.
 * @returns {string} Anzeigbare Fehlermeldung.
 */
export function getApiErrorMessage(error, fallback) {
    if (!isRecord(error)) return fallback
    const response = isRecord(error['response']) ? error['response'] : null
    const data = response && isRecord(response['data']) ? response['data'] : null
    const message = data && typeof data['message'] === 'string' ? data['message'] : ''
    if (message.trim() !== '') return message
    return typeof error['message'] === 'string' && error['message'].trim() !== ''
        ? error['message']
        : fallback
}

/**
 * Liefert die erste Meldung eines bestimmten Feldes aus einer API-Antwort.
 *
 * @param {unknown} error Aufgefangener Fehler.
 * @param {string} field Feldname.
 * @returns {string} Erste Fehlermeldung oder ein leerer String.
 */
export function getApiFieldError(error, field) {
    return getApiValidationErrors(error)[field]?.[0] ?? ''
}
