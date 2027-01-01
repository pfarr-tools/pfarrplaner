/**
 * Typisierter Client für den Dienste-Katalog.
 */

import { resolveApiClientSource } from './apiTransport.js'

/** @typedef {import('./apiTransport.js').ApiClientSource} ApiClientSource */
/** @typedef {import('../types/openapi.generated').MinistryOption} MinistryOption */

/**
 * Lädt alle konfigurierten Dienste.
 *
 * @param {ApiClientSource} api API-Client.
 * @param {import('axios').AxiosRequestConfig} [config] Optionale Anfragekonfiguration.
 * @returns {Promise<MinistryOption[]>} Dienstkategorien.
 */
export async function fetchMinistries(api, config) {
    const client = resolveApiClientSource(api)
    const response = config
        ? await client.get(route('api.ministries.list'), config)
        : await client.get(route('api.ministries.list'))
    if (!Array.isArray(response?.data)) {
        throw new Error('Ungültige Antwort der Dienste-Liste.')
    }
    return /** @type {MinistryOption[]} */ (response.data)
}
