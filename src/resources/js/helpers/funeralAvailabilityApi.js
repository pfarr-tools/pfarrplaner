/**
 * Typisierter Client für die Beerdigungsverfügbarkeit.
 */

import { isRecord, resolveApiClientSource } from './apiTransport.js'

/** @typedef {import('./apiTransport.js').ApiClientSource} ApiClientSource */
/** @typedef {import('../types/openapi.generated').FuneralAfterDutyResponse} FuneralAfterDutyResponse */
/** @typedef {import('../types/openapi.generated').FuneralAvailabilityPoolsResponse} FuneralAvailabilityPoolsResponse */
/** @typedef {import('../types/openapi.generated').FuneralAvailabilityUser} FuneralAvailabilityUser */
/** @typedef {import('../types/openapi.generated').FuneralPastorContextResponse} FuneralPastorContextResponse */

/**
 * Lädt aktive Poolmaster-Dienste einer Gemeinde.
 *
 * @param {ApiClientSource} api API-Client.
 * @param {number|string} cityId Gemeinde-ID.
 * @returns {Promise<FuneralAvailabilityPoolsResponse['pools']>} Aktive Dienste.
 */
export async function fetchFuneralAvailabilityPools(api, cityId) {
    const response = await resolveApiClientSource(api).get(
        route('api.funeral-availability.pools', { city: cityId }),
    )
    const data = isRecord(response?.data) ? response.data : {}
    return Array.isArray(data['pools'])
        ? /** @type {FuneralAvailabilityPoolsResponse['pools']} */ (data['pools'])
        : []
}

/**
 * Lädt die Verfügbarkeit der Poolmitglieder an einem Tag.
 *
 * @param {ApiClientSource} api API-Client.
 * @param {number|string} poolmasterId Poolmaster-ID.
 * @param {number|string} cityId Gemeinde-ID.
 * @param {string} date Kalendertag in Europe/Berlin.
 * @param {number|string|null} [excludeServiceId] Auszuschließender Gottesdienst.
 * @returns {Promise<FuneralAvailabilityUser[]>} Verfügbarkeit der Mitglieder.
 */
export async function fetchFuneralAvailabilityMembers(
    api,
    poolmasterId,
    cityId,
    date,
    excludeServiceId = null,
) {
    const url = route('api.funeral-availability.members', {
        poolmaster: poolmasterId,
        city: cityId,
        date,
    })
    const client = resolveApiClientSource(api)
    const response =
        excludeServiceId !== null
            ? await client.get(url, { params: { exclude_service_id: excludeServiceId } })
            : await client.get(url)
    const data = isRecord(response?.data) ? response.data : {}
    return Array.isArray(data['users'])
        ? /** @type {FuneralAvailabilityUser[]} */ (data['users'])
        : []
}

/**
 * Lädt den Abwesenheitskontext der zuständigen Person.
 *
 * @param {ApiClientSource} api API-Client.
 * @param {number|string} poolmasterId Poolmaster-ID.
 * @param {number|string} cityId Gemeinde-ID.
 * @param {number|string} pastorId Personen-ID.
 * @returns {Promise<FuneralPastorContextResponse|null>} Kontext oder null.
 */
export async function fetchFuneralPastorContext(api, poolmasterId, cityId, pastorId) {
    const response = await resolveApiClientSource(api).get(
        route('api.funeral-availability.pastor-context', {
            poolmaster: poolmasterId,
            city: cityId,
            pastor: pastorId,
        }),
    )
    return isRecord(response?.data)
        ? /** @type {FuneralPastorContextResponse} */ (/** @type {unknown} */ (response.data))
        : null
}

/**
 * Lädt die Verfügbarkeit nach Ende eines Poolmaster-Dienstes.
 *
 * @param {ApiClientSource} api API-Client.
 * @param {number|string} poolmasterId Poolmaster-ID.
 * @param {number|string} cityId Gemeinde-ID.
 * @param {number|string} pastorId Personen-ID.
 * @returns {Promise<FuneralAfterDutyResponse>} Kalenderdaten.
 */
export async function fetchFuneralAfterDuty(api, poolmasterId, cityId, pastorId) {
    const response = await resolveApiClientSource(api).get(
        route('api.funeral-availability.after-duty', {
            poolmaster: poolmasterId,
            city: cityId,
            pastor: pastorId,
        }),
    )
    const data = isRecord(response?.data) ? response.data : {}
    return {
        days: Array.isArray(data['days'])
            ? /** @type {FuneralAfterDutyResponse['days']} */ (data['days'])
            : [],
        direct_contact_required: data['direct_contact_required'] === true,
    }
}
