/**
 * Typisierter Client für Abwesenheits-Workflow und Poolmaster-Zeiträume.
 */

import { isRecord, resolveApiClientSource } from './apiTransport.js'

/** @typedef {import('./apiTransport.js').ApiClientSource} ApiClientSource */
/** @typedef {import('../types/openapi.generated').AbsencePoolmasterPeriodRecord} AbsencePoolmasterPeriodRecord */
/** @typedef {import('../types/openapi.generated').AbsenceWorkflowRecord} AbsenceWorkflowRecord */

/**
 * Lädt Poolmaster-Einträge im Zeitraum einer Abwesenheit.
 *
 * @param {ApiClientSource} api API-Client.
 * @param {number|string} absenceId Abwesenheits-ID.
 * @param {string} from Beginn im Format YYYY-MM-DD.
 * @param {string} to Ende im Format YYYY-MM-DD.
 * @returns {Promise<AbsencePoolmasterPeriodRecord[]>} Überlappende Poolmaster-Einträge.
 */
export async function fetchAbsencePoolmasters(api, absenceId, from, to) {
    const response = await resolveApiClientSource(api).get(
        route('api.absences.poolmasters.period', { absence: absenceId }),
        { params: { from, to } },
    )
    const data = isRecord(response?.data) ? response.data : {}
    return Array.isArray(data['poolmasters'])
        ? /** @type {AbsencePoolmasterPeriodRecord[]} */ (data['poolmasters'])
        : []
}

/**
 * Markiert eine Abwesenheit als geprüft.
 *
 * @param {ApiClientSource} api API-Client.
 * @param {number|string} absenceId Abwesenheits-ID.
 * @returns {Promise<AbsenceWorkflowRecord|null>} Aktualisierter Datensatz.
 */
export async function checkAbsenceWorkflow(api, absenceId) {
    const response = await resolveApiClientSource(api).post(
        route('api.absence.set-checked', { absence: absenceId }),
    )
    return isRecord(response?.data) ? /** @type {AbsenceWorkflowRecord} */ (response.data) : null
}

/**
 * Markiert eine Abwesenheit als genehmigt.
 *
 * @param {ApiClientSource} api API-Client.
 * @param {number|string} absenceId Abwesenheits-ID.
 * @returns {Promise<AbsenceWorkflowRecord|null>} Aktualisierter Datensatz.
 */
export async function approveAbsenceWorkflow(api, absenceId) {
    const response = await resolveApiClientSource(api).post(
        route('api.absence.set-approved', { absence: absenceId }),
    )
    return isRecord(response?.data) ? /** @type {AbsenceWorkflowRecord} */ (response.data) : null
}

/**
 * Löscht eine Abwesenheit über die Workflow-API.
 *
 * @param {ApiClientSource} api API-Client.
 * @param {number|string} absenceId Abwesenheits-ID.
 * @returns {Promise<void>}
 */
export async function deleteAbsenceWorkflow(api, absenceId) {
    await resolveApiClientSource(api).delete(route('api.absence.destroy', { absence: absenceId }))
}
