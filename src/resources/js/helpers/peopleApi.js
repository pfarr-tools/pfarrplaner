/**
 * Typisierter Client für Personen- und Teamauswahlen.
 */

import { isRecord, resolveApiClientSource } from './apiTransport.js'

/** @typedef {import('./apiTransport.js').ApiClientSource} ApiClientSource */
/** @typedef {import('../types/openapi.generated').ListedPerson} ListedPerson */
/** @typedef {import('../types/openapi.generated').PeopleEmailResponse} PeopleEmailResponse */
/** @typedef {import('../types/openapi.generated').PeopleSelectResponse} PeopleSelectResponse */

/**
 * Lädt sichtbare Personen und Teams für Auswahllisten.
 *
 * @param {ApiClientSource} api API-Client.
 * @param {import('axios').AxiosRequestConfig} [config] Optionale Anfragekonfiguration.
 * @returns {Promise<PeopleSelectResponse>} Personen und Teams.
 */
export async function fetchPeopleSelect(api, config) {
    const client = resolveApiClientSource(api)
    const response = config
        ? await client.get(route('api.people.select'), config)
        : await client.get(route('api.people.select'))
    const data = isRecord(response?.data) ? response.data : {}
    if (!Array.isArray(data['users']) || !Array.isArray(data['teams'])) {
        throw new Error('Ungültige Antwort der Personenauswahl.')
    }
    return {
        users: /** @type {ListedPerson[]} */ (data['users']),
        teams: /** @type {PeopleSelectResponse['teams']} */ (data['teams']),
    }
}

/**
 * Sucht Personen nach einem Namen.
 *
 * @param {ApiClientSource} api API-Client.
 * @param {string} searchString Suchbegriff.
 * @returns {Promise<ListedPerson[]>} Gefundene Personen.
 */
export async function searchPeople(api, searchString) {
    const response = await resolveApiClientSource(api).post(
        route('api.people.search', { searchString }),
    )
    return Array.isArray(response?.data) ? /** @type {ListedPerson[]} */ (response.data) : []
}

/**
 * Sucht eine Person anhand ihrer E-Mail-Adresse.
 *
 * @param {ApiClientSource} api API-Client.
 * @param {string} email E-Mail-Adresse.
 * @returns {Promise<PeopleEmailResponse>} Gefundene Person oder null.
 */
export async function findPersonByEmail(api, email) {
    const response = await resolveApiClientSource(api).post(route('api.people.email'), { email })
    const data = /** @type {Partial<PeopleEmailResponse>|undefined} */ (response?.data)
    return { person: data?.person ?? null }
}

/**
 * Aktiviert eine Person für einen Gemeindekontext.
 *
 * @param {ApiClientSource} api API-Client.
 * @param {number|string} userId Personen-ID.
 * @param {number|string} cityId Gemeinde-ID.
 * @returns {Promise<boolean>} Ob die Aktivierung bestätigt wurde.
 */
export async function activatePerson(api, userId, cityId) {
    const response = await resolveApiClientSource(api).post(
        route('api.people.activate', { user: userId, city: cityId }),
    )
    return response?.data === true
}
