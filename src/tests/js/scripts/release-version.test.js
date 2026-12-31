import { describe, expect, it } from 'vitest'
import releaseVersion from '../../../scripts/release-version.js'

const { calendarYearInBerlin, determineAutomaticReleaseType, parseCalVer, resolveReleasePlan } =
    releaseVersion

const january2027 = '2027-01-15T12:00:00.000Z'
const january2028 = '2028-01-15T12:00:00.000Z'

describe('release-version', () => {
    it('parses Pfarrplaner versions', () => {
        expect(parseCalVer('2026.26.3')).toEqual({ year: 2026, minor: 26, patch: 3 })
        expect(() => parseCalVer('v2026.26.3')).toThrow('YYYY.MINOR.PATCH')
    })

    it('uses Europe/Berlin for the calendar year boundary', () => {
        expect(calendarYearInBerlin('2026-12-31T22:59:59.999Z')).toBe(2026)
        expect(calendarYearInBerlin('2026-12-31T23:00:00.000Z')).toBe(2027)
        expect(calendarYearInBerlin('2027-12-31T22:59:59.999Z')).toBe(2027)
        expect(calendarYearInBerlin('2027-12-31T23:00:00.000Z')).toBe(2028)
    })

    it.each([
        ['2026.26.3', 'patch', january2027, '2027.0.1'],
        ['2026.26.3', 'minor', january2027, '2027.1.0'],
        ['2027.0.1', 'patch', '2027-06-01T12:00:00.000Z', '2027.0.2'],
        ['2027.0.2', 'minor', '2027-06-01T12:00:00.000Z', '2027.1.0'],
        ['2027.1.4', 'minor', '2027-06-01T12:00:00.000Z', '2027.2.0'],
        ['2026.26.3', 'patch', january2028, '2028.0.1'],
        ['2026.26.3', 'minor', january2028, '2028.1.0'],
    ])(
        'resolves %s with %s in the target year to %s',
        (currentVersion, releaseType, now, expected) => {
            const plan = resolveReleasePlan({ currentVersion, requestedType: releaseType, now })
            expect(plan.version).toBe(expected)
            expect(plan.releaseType).toBe(releaseType)
        },
    )

    it('applies the year basis before the release type without publishing it', () => {
        const patchPlan = resolveReleasePlan({
            currentVersion: '2026.26.3',
            requestedType: 'patch',
            now: january2027,
        })
        expect(patchPlan).toMatchObject({
            baseVersion: '2027.0.0',
            version: '2027.0.1',
            releaseType: 'patch',
            yearRollover: true,
            calendarYear: 2027,
        })

        const minorPlan = resolveReleasePlan({
            currentVersion: '2026.26.3',
            requestedType: 'minor',
            now: january2027,
        })
        expect(minorPlan).toMatchObject({
            baseVersion: '2027.0.0',
            version: '2027.1.0',
            releaseType: 'minor',
            yearRollover: true,
        })
    })

    it('does not treat the Berlin New Year boundary as already rolled over in UTC', () => {
        const before = resolveReleasePlan({
            currentVersion: '2026.26.3',
            requestedType: 'patch',
            now: '2026-12-31T22:59:59.000Z',
        })
        expect(before.version).toBe('2026.26.4')
        expect(before.yearRollover).toBe(false)

        const atBoundary = resolveReleasePlan({
            currentVersion: '2026.26.3',
            requestedType: 'patch',
            now: '2026-12-31T23:00:00.000Z',
        })
        expect(atBoundary.version).toBe('2027.0.1')
        expect(atBoundary.yearRollover).toBe(true)
    })

    it('does not bump a version just because time passes without a release call', () => {
        const current = '2026.26.3'
        expect(parseCalVer(current)).toEqual({ year: 2026, minor: 26, patch: 3 })
    })

    it.each([
        'abc1234 feat(profile): Tokenverwaltung verlinken',
        'abc1234 feat: Neue Funktion',
        'feat(calendar): Termin ergänzen',
        'feat: Neue Funktion',
    ])('detects feature commits in automatic mode: %s', (commitLine) => {
        expect(determineAutomaticReleaseType([commitLine])).toBe('minor')
    })

    it.each([
        'abc1234 fix(caldav): Fehler beheben.',
        'abc1234 chore: Abhängigkeiten aktualisieren',
        'fix: Fehler beheben.',
    ])('selects patch for non-feature commits: %s', (commitLine) => {
        expect(determineAutomaticReleaseType(commitLine)).toBe('patch')
    })

    it('applies automatic feature and patch selection across the year boundary', () => {
        expect(
            resolveReleasePlan({
                currentVersion: '2026.26.3',
                now: january2027,
                commitLog: 'abc1234 feat(calendar): Neue Jahresansicht',
            }).version,
        ).toBe('2027.1.0')

        expect(
            resolveReleasePlan({
                currentVersion: '2026.26.3',
                now: january2027,
                commitLog: 'abc1234 fix(calendar): Fehler beheben.',
            }).version,
        ).toBe('2027.0.1')

        expect(
            resolveReleasePlan({
                currentVersion: '2026.26.4',
                now: '2026-12-31T12:00:00.000Z',
                commitLog: 'abc1234 feat(calendar): Neue Funktion',
            }).version,
        ).toBe('2026.27.0')
    })

    it('increments existing releases without a year rollover', () => {
        expect(
            resolveReleasePlan({
                currentVersion: '2026.26.4',
                requestedType: 'patch',
                now: '2026-12-31T12:00:00.000Z',
            }).version,
        ).toBe('2026.26.5')
        expect(
            resolveReleasePlan({
                currentVersion: '2026.26.4',
                requestedType: 'minor',
                now: '2026-12-31T12:00:00.000Z',
            }).version,
        ).toBe('2026.27.0')
    })

    it('rejects major so no artificial future year can be created', () => {
        expect(() =>
            resolveReleasePlan({
                currentVersion: '2026.26.3',
                requestedType: 'major',
                now: january2027,
            }),
        ).toThrow('major')
        expect(() =>
            resolveReleasePlan({
                currentVersion: '2026.26.3',
                requestedType: 'major',
                now: '2026-12-31T12:00:00.000Z',
            }),
        ).toThrow('YYYY.MINOR.PATCH')
    })

    it('rejects invalid release types and versions in future calendar years', () => {
        expect(() =>
            resolveReleasePlan({
                currentVersion: '2026.26.3',
                requestedType: 'release',
                now: january2027,
            }),
        ).toThrow('Unbekannter Release-Typ')
        expect(() =>
            resolveReleasePlan({
                currentVersion: '2027.0.1',
                requestedType: 'patch',
                now: '2026-12-31T12:00:00.000Z',
            }),
        ).toThrow('noch nicht begonnen')
    })
})
