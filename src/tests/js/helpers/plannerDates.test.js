import { describe, expect, it } from 'vitest'
import { Settings } from 'luxon'
import {
    formatPlannerDateForDisplay,
    plannerValueToPickerDate,
    serializePlannerDateToBerlinDateString,
    serializePlannerDateToUtc,
} from '../../../resources/js/helpers/plannerDates'

describe('plannerDates', () => {
    it('parses native dates as Berlin calendar days', () => {
        const value = new Date('2026-05-05T22:00:00.000Z')
        const previousGlobalMoment = globalThis.moment
        const previousWindowMoment = window.moment
        globalThis.moment = undefined
        window.moment = undefined

        try {
            expect(formatPlannerDateForDisplay(value)).toBe('06.05.2026')
            expect(serializePlannerDateToBerlinDateString(value)).toBe('2026-05-06')
        } finally {
            globalThis.moment = previousGlobalMoment
            window.moment = previousWindowMoment
        }
    })

    it('parses date-only strings as Berlin midnight', () => {
        const previousZone = Settings.defaultZone
        Settings.defaultZone = 'Pacific/Kiritimati'

        try {
            expect(serializePlannerDateToUtc('2026-05-06')).toBe('2026-05-05T22:00:00.000Z')
        } finally {
            Settings.defaultZone = previousZone
        }
    })

    it('parses local datetime strings without changing their Berlin time', () => {
        const previousZone = Settings.defaultZone
        Settings.defaultZone = 'Pacific/Kiritimati'

        try {
            expect(formatPlannerDateForDisplay('2026-05-06 09:30:45', 'dd.MM.yyyy HH:mm:ss')).toBe(
                '06.05.2026 09:30:45',
            )
            expect(serializePlannerDateToUtc('2026-05-06 09:30:45')).toBe(
                '2026-05-05T22:00:00.000Z',
            )
        } finally {
            Settings.defaultZone = previousZone
        }
    })

    it('converts offset instants to the Berlin calendar day', () => {
        const previousGlobalMoment = globalThis.moment
        const previousWindowMoment = window.moment
        globalThis.moment = undefined
        window.moment = undefined

        try {
            expect(formatPlannerDateForDisplay('2026-05-05T23:30:15+01:00')).toBe('06.05.2026')
        } finally {
            globalThis.moment = previousGlobalMoment
            window.moment = previousWindowMoment
        }
    })

    it('uses the legacy dayjs alias for non-ISO date strings', () => {
        const previousGlobalMoment = globalThis.moment
        globalThis.moment = window.moment

        try {
            expect(formatPlannerDateForDisplay('08/03/2026')).toBe('03.08.2026')
        } finally {
            globalThis.moment = previousGlobalMoment
        }
    })

    it('parses legacy date objects that expose toDate', () => {
        /** Converts the legacy date object to its native date value.
         * @returns {Date} The legacy object date.
         */
        function toDate() {
            return new Date('2026-05-05T22:00:00.000Z')
        }

        const value = { toDate }
        const previousGlobalMoment = globalThis.moment
        const previousWindowMoment = window.moment
        globalThis.moment = undefined
        window.moment = undefined

        try {
            expect(formatPlannerDateForDisplay(value)).toBe('06.05.2026')
        } finally {
            globalThis.moment = previousGlobalMoment
            window.moment = previousWindowMoment
        }
    })

    it('keeps picker dates at noon in Berlin', () => {
        const pickerDate = plannerValueToPickerDate('2026-05-06')

        expect(pickerDate).toBeInstanceOf(Date)
        expect(pickerDate?.toISOString()).toBe('2026-05-06T10:00:00.000Z')
        expect(formatPlannerDateForDisplay(pickerDate)).toBe('06.05.2026')
    })

    it('returns null or an empty display value for unsupported inputs', () => {
        const previousGlobalMoment = globalThis.moment
        const previousWindowMoment = window.moment
        globalThis.moment = undefined
        window.moment = undefined

        try {
            expect(plannerValueToPickerDate(null)).toBeNull()
            expect(formatPlannerDateForDisplay('not-a-date')).toBe('')
            expect(serializePlannerDateToUtc(null)).toBeNull()
            expect(serializePlannerDateToBerlinDateString('not-a-date')).toBe('not-a-date')
            expect(formatPlannerDateForDisplay('prefix-2026-05-06')).toBe('')
            expect(formatPlannerDateForDisplay('prefix-2026-05-06 09:30:45')).toBe('')
            expect(formatPlannerDateForDisplay('2026-05-06 09:30:45-suffix')).toBe('')
            expect(formatPlannerDateForDisplay('prefix-2026-05-06 09:30:45-suffix')).toBe('')
            expect(formatPlannerDateForDisplay({ toDate: 'not-callable' })).toBe('')

            /** Returns a valid date string from an unsupported object.
             * @returns {string} The date string.
             */
            function toString() {
                return '2026-05-06'
            }

            expect(formatPlannerDateForDisplay({ toString })).toBe('')
        } finally {
            globalThis.moment = previousGlobalMoment
            window.moment = previousWindowMoment
        }
    })

    it('serializes planner datetimes to utc iso strings', () => {
        expect(serializePlannerDateToUtc('2026-08-03T23:59:59+02:00', { endOfDay: true })).toBe(
            '2026-08-03T21:59:59.000Z',
        )
    })

    it('sets end-of-day from a time earlier in the day', () => {
        expect(serializePlannerDateToUtc('2026-08-03T10:15:00+02:00', { endOfDay: true })).toBe(
            '2026-08-03T21:59:59.000Z',
        )
    })

    it('serializes planner dates to berlin calendar date strings', () => {
        expect(serializePlannerDateToBerlinDateString('2026-08-03T23:59:59+02:00')).toBe(
            '2026-08-03',
        )
    })

    it('formats stored utc instants as berlin display dates', () => {
        const previousTimezone = process.env.TZ
        process.env.TZ = 'Pacific/Kiritimati'

        try {
            expect(formatPlannerDateForDisplay('2026-05-05T22:00:00.000Z')).toBe('06.05.2026')
            expect(formatPlannerDateForDisplay('2026-05-07T21:59:59.000Z')).toBe('07.05.2026')
        } finally {
            if (previousTimezone === undefined) {
                delete process.env.TZ
            } else {
                process.env.TZ = previousTimezone
            }
        }
    })

    it('converts stored utc instants to stable picker dates', () => {
        const pickerDate = plannerValueToPickerDate('2026-05-05T22:00:00.000Z')

        expect(pickerDate).toBeInstanceOf(Date)
        expect(formatPlannerDateForDisplay(pickerDate)).toBe('06.05.2026')
    })
})
