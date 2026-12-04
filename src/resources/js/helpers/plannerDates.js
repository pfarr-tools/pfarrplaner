import { DateTime } from 'luxon'

const BERLIN_TIMEZONE = 'Europe/Berlin'

/**
 * Interpret a planner value as a DateTime in Europe/Berlin.
 *
 * Supported inputs are Date instances, ISO-like strings and legacy date
 * objects exposing toDate(), including the dayjs alias window.moment.
 *
 * @param {unknown} value Raw value coming from a planner form or picker.
 * @returns {DateTime|null} Normalized date or null for unsupported values.
 */
function dateTimeFromValue(value) {
    if (!value) return null

    if (value instanceof Date) {
        return DateTime.fromJSDate(value).setZone(BERLIN_TIMEZONE)
    }

    if (typeof value === 'string') {
        if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
            return DateTime.fromISO(value, { zone: BERLIN_TIMEZONE })
        }

        if (/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(value)) {
            return DateTime.fromFormat(value, 'yyyy-MM-dd HH:mm:ss', { zone: BERLIN_TIMEZONE })
        }

        const iso = DateTime.fromISO(value, { setZone: true })
        if (iso.isValid) {
            return iso.setZone(BERLIN_TIMEZONE)
        }
    }

    if (typeof value === 'object' && 'toDate' in value && typeof value.toDate === 'function') {
        return DateTime.fromJSDate(/** @type {Date} */ (value.toDate())).setZone(BERLIN_TIMEZONE)
    }

    const legacyGlobals = /** @type {{ moment?: typeof import('dayjs') }} */ (
        /** @type {unknown} */ (globalThis)
    )
    const parsed = legacyGlobals.moment?.(/** @type {import('dayjs').ConfigType} */ (value))
    if (parsed?.isValid?.() && typeof parsed.toDate === 'function') {
        return DateTime.fromJSDate(parsed.toDate()).setZone(BERLIN_TIMEZONE)
    }

    return null
}

/**
 * Serialize a planner date as an UTC instant, optionally at the end of the day.
 *
 * @param {unknown} value Raw planner date value.
 * @param {{ endOfDay?: boolean }} [options] Whether the day boundary is used.
 * @returns {string|null} UTC ISO string or null for empty values.
 */
export function serializePlannerDateToUtc(value, { endOfDay = false } = {}) {
    const dateTime = dateTimeFromValue(value)
    if (!dateTime) return /** @type {string|null} */ (value)

    const normalized = endOfDay
        ? dateTime.set({ hour: 23, minute: 59, second: 59, millisecond: 0 })
        : dateTime.startOf('day')

    return normalized.toUTC().toISO({ suppressMilliseconds: false })
}

/**
 * Serialize a planner date as a calendar day in Europe/Berlin.
 *
 * @param {unknown} value Raw planner date value.
 * @returns {string} Berlin calendar date string.
 */
export function serializePlannerDateToBerlinDateString(value) {
    const dateTime = dateTimeFromValue(value)
    return dateTime ? dateTime.toFormat('yyyy-MM-dd') : /** @type {string} */ (value)
}

/**
 * Convert a planner value into a noon Date for date picker components.
 *
 * @param {unknown} value Raw planner date value.
 * @returns {Date|null} Stable picker date or null for unsupported values.
 */
export function plannerValueToPickerDate(value) {
    const dateTime = dateTimeFromValue(value)
    return dateTime
        ? dateTime.set({ hour: 12, minute: 0, second: 0, millisecond: 0 }).toJSDate()
        : null
}

/**
 * Format a planner date for display in Europe/Berlin.
 *
 * @param {unknown} value Raw planner date value.
 * @param {string} [format] Luxon format token string.
 * @returns {string} Formatted date or an empty string for unsupported values.
 */
export function formatPlannerDateForDisplay(value, format = 'dd.MM.yyyy') {
    const dateTime = dateTimeFromValue(value)
    return dateTime ? dateTime.toFormat(format) : ''
}
