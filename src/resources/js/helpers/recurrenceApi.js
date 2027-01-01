/**
 * Lädt die dauerhaften Serienausnahmen eines Gottesdiensts.
 *
 * @param {() => import('axios').AxiosInstance} api API-Client-Fabrik.
 * @param {number|string} serviceId Gottesdienst-ID.
 * @returns {Promise<import('../types/recurrence').RecurrenceExceptionRecord[]>} Ausnahmen.
 */
export async function fetchRecurrenceExceptions(api, serviceId) {
    const response = await api().get(
        route('api.service.recurrence-exceptions.index', { service: serviceId }),
    )
    const payload =
        /** @type {import('../types/recurrence').RecurrenceExceptionListResponse|undefined} */ (
            response.data
        )
    return payload && Array.isArray(payload.data) ? payload.data : []
}

/**
 * Legt eine dauerhafte Serienausnahme an.
 *
 * @param {() => import('axios').AxiosInstance} api API-Client-Fabrik.
 * @param {number|string} serviceId Gottesdienst-ID.
 * @param {import('../types/recurrence').RecurrenceExceptionInput} payload Ausnahmedaten.
 * @returns {Promise<import('../types/recurrence').RecurrenceExceptionRecord|null>} Gespeicherte Ausnahme.
 */
export async function createRecurrenceException(api, serviceId, payload) {
    const response = await api().post(
        route('api.service.recurrence-exceptions.store', { service: serviceId }),
        payload,
    )
    const data =
        /** @type {import('../types/recurrence').RecurrenceExceptionResponse|undefined} */ (
            response.data
        )
    return data?.data ?? null
}

/**
 * Entfernt eine dauerhafte Serienausnahme.
 *
 * @param {() => import('axios').AxiosInstance} api API-Client-Fabrik.
 * @param {number|string} serviceId Gottesdienst-ID.
 * @param {number|string} exceptionId Ausnahmedaten-ID.
 * @returns {Promise<void>}
 */
export async function deleteRecurrenceException(api, serviceId, exceptionId) {
    await api().delete(
        route('api.service.recurrence-exceptions.destroy', {
            service: serviceId,
            exception: exceptionId,
        }),
    )
}

/**
 * Fragt die unverbindliche Serienvorschau inklusive Abdeckungswarnungen ab.
 *
 * @param {() => import('axios').AxiosInstance} api API-Client-Fabrik.
 * @param {number|string} serviceId Gottesdienst-ID.
 * @param {import('../types/recurrence').RecurrencePreviewInput} input Vorschauwerte.
 * @returns {Promise<import('../types/recurrence').RecurrencePreviewResponse>} Vorschau.
 */
export async function previewRecurrence(api, serviceId, input) {
    const response = await api().post(
        route('api.service.recurrence.preview', { service: serviceId }),
        input,
    )
    const payload =
        /** @type {Partial<import('../types/recurrence').RecurrencePreviewResponse>|undefined} */ (
            response.data
        )
    return {
        service_id: payload?.service_id ?? serviceId,
        coverage_complete: Boolean(payload?.coverage_complete),
        warnings: Array.isArray(payload?.warnings) ? payload.warnings : [],
        occurrences: Array.isArray(payload?.occurrences) ? payload.occurrences : [],
    }
}
