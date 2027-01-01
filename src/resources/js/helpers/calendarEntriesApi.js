/**
 * Serialisiert Filter einer Kalenderbereichsabfrage für die API.
 *
 * @param {import('../types/calendarEntries').CalendarEntryQuery} query Abfrageparameter.
 * @returns {import('../types/openapi.generated').CalendarEntriesQuery} HTTP-Query-Parameter.
 */
export function buildCalendarEntryParams(query) {
    /** @type {import('../types/openapi.generated').CalendarEntriesQuery} */
    const params = {
        from: query.from,
        to: query.to,
    }
    if (query.types && query.types.length > 0) params.types = query.types.join(',')
    if (query.sourceTypes && query.sourceTypes.length > 0)
        params.source_types = query.sourceTypes.join(',')
    if (query.cityIds && query.cityIds.length > 0) params.city_ids = query.cityIds.join(',')
    if (query.organizationIds && query.organizationIds.length > 0)
        params.organization_ids = query.organizationIds.join(',')
    if (query.userIds && query.userIds.length > 0) params.user_ids = query.userIds.join(',')
    if (query.tagIds && query.tagIds.length > 0) params.tag_ids = query.tagIds.join(',')
    if (typeof query.busy === 'boolean') params.busy = query.busy

    return params
}

/**
 * Lädt autorisierte Kalendereinträge über den zentralen API-Endpunkt.
 *
 * @param {() => import('axios').AxiosInstance} api API-Client-Fabrik.
 * @param {import('../types/calendarEntries').CalendarEntryQuery} query Abfrageparameter.
 * @returns {Promise<import('../types/calendarEntries').CalendarEntryPresentation[]>} Autorisierte Einträge.
 */
export async function fetchCalendarEntries(api, query) {
    const client = typeof api === 'function' ? api() : api
    const response = await client.get(route('calendar.entries'), {
        params: buildCalendarEntryParams(query),
    })
    /** @type {import('../types/calendarEntries').CalendarEntriesResponse|undefined} */
    const payload = response.data
    return payload && Array.isArray(payload.data) ? payload.data : []
}
