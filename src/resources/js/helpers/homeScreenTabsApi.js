/**
 * Typisierter Client für Startbildschirm-Reiter.
 */

import { isRecord, resolveApiClientSource } from './apiTransport.js'

/** @typedef {import('./apiTransport.js').ApiClientSource} ApiClientSource */
/** @typedef {import('../types/openapi.generated').HomeScreenTabCountResponse} HomeScreenTabCountResponse */
/** @typedef {import('../types/openapi.generated').HomeScreenTabData} HomeScreenTabData */

/**
 * Lädt die Inhalte eines Reiters.
 *
 * @param {ApiClientSource} api API-Client.
 * @param {string} tabKey Reiterschlüssel.
 * @param {import('axios').AxiosRequestConfig} [config] Optionale Anfragekonfiguration.
 * @returns {Promise<HomeScreenTabData|null>} Reiterdaten oder null.
 */
export async function fetchHomeScreenTab(api, tabKey, config) {
    const client = resolveApiClientSource(api)
    const response = config
        ? await client.get(route('api.tab', { tab: tabKey }), config)
        : await client.get(route('api.tab', { tab: tabKey }))
    const payload = isRecord(response?.data) ? response.data : null
    const data = payload && isRecord(payload['data']) ? payload['data'] : null
    if (!data) return null
    return /** @type {HomeScreenTabData} */ (data)
}

/**
 * Lädt die Eintragszahl eines Reiters.
 *
 * @param {ApiClientSource} api API-Client.
 * @param {string} tabKey Reiterschlüssel.
 * @param {import('axios').AxiosRequestConfig} [config] Optionale Anfragekonfiguration.
 * @returns {Promise<HomeScreenTabCountResponse|null>} Gültige Zählerdaten oder null.
 */
export async function fetchHomeScreenTabCount(api, tabKey, config) {
    const client = resolveApiClientSource(api)
    const response = config
        ? await client.get(route('api.tab.count', { tab: tabKey }), config)
        : await client.get(route('api.tab.count', { tab: tabKey }))
    const data = isRecord(response?.data) ? response.data : null
    if (
        !data ||
        typeof data['key'] !== 'string' ||
        typeof data['count'] !== 'number' ||
        !Number.isFinite(data['count'])
    ) {
        return null
    }
    return { key: data['key'], count: data['count'] }
}
