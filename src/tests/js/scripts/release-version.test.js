import { describe, expect, it } from 'vitest'
import releaseVersion from '../../../scripts/release-version.js'

const {
    calendarYearInBerlin,
    compareVersions,
    determineReleaseType,
    parseCalVer,
    parseCommit,
    parseSemVer,
    parseVersion,
    resolveReleasePlan,
    selectLatestReleaseTag,
} = releaseVersion

describe('release-version', () => {
    it('parses CalVer, SemVer and eras', () => {
        expect(parseCalVer('2026.26.3')).toEqual({ year: 2026, minor: 26, patch: 3 })
        expect(parseSemVer('3.4.5')).toEqual({ major: 3, minor: 4, patch: 5 })
        expect(parseVersion('2026.26.3').era).toBe('calver')
        expect(parseVersion('3.0.0')).toEqual({ era: 'semver', major: 3, minor: 0, patch: 0 })
        expect(() => parseSemVer('v3.0.0')).toThrow('MAJOR.MINOR.PATCH')
    })

    it('uses Europe/Berlin for the legacy calendar year boundary', () => {
        expect(calendarYearInBerlin('2026-12-31T22:59:59.999Z')).toBe(2026)
        expect(calendarYearInBerlin('2026-12-31T23:00:00.000Z')).toBe(2027)
    })

    it('detects conventional release types and highest level', () => {
        expect(determineReleaseType([{ hash: 'a', message: 'fix: Fehler beheben.' }])).toBe('patch')
        expect(
            determineReleaseType([{ hash: 'a', message: 'perf(calendar): Abfrage beschleunigen' }]),
        ).toBe('patch')
        expect(determineReleaseType([{ hash: 'a', message: 'feat(calendar): Neue Ansicht' }])).toBe(
            'minor',
        )
        expect(
            determineReleaseType([
                { hash: 'a', message: 'fix: Fehler beheben.' },
                { hash: 'b', message: 'feat: Neue Funktion' },
            ]),
        ).toBe('minor')
        expect(determineReleaseType([{ hash: 'a', message: 'feat!: Inkompatible Änderung' }])).toBe(
            'major',
        )
        expect(
            determineReleaseType([
                { hash: 'a', message: 'fix: Kompatibilität\n\nBREAKING CHANGE: API geändert.' },
            ]),
        ).toBe('major')
        expect(
            determineReleaseType([
                {
                    hash: 'a',
                    message: 'chore: Aufräumen\n\nBREAKING-CHANGE: Konfiguration geändert',
                },
            ]),
        ).toBe('major')
    })

    it('ignores docs, tests, chores, release commits, merges, reverts and empty ranges', () => {
        expect(
            determineReleaseType([
                { hash: 'a', message: 'docs: Handbuch aktualisieren' },
                { hash: 'b', message: 'test: Tests ergänzen' },
                { hash: 'c', message: 'chore: Abhängigkeiten aktualisieren' },
                { hash: 'd', message: 'refactor: Struktur aufräumen' },
                { hash: 'e', message: 'style: Formatierung' },
                { hash: 'f', message: 'ci: Workflow anpassen' },
                { hash: 'g', message: 'build: Build anpassen' },
                { hash: 'h', message: 'chore(release): 3.0.0' },
                { hash: 'i', message: 'Merge pull request #1 from feature' },
                { hash: 'j', message: 'Revert "feat: Neue Funktion"\n\nThis reverts commit abc.' },
                { hash: 'k', message: 'revert: feat: Neue Funktion zurücknehmen' },
            ]),
        ).toBeNull()
        expect(determineReleaseType([])).toBeNull()
        expect(determineReleaseType('')).toBeNull()
    })

    it('bumps SemVer according to the highest commit type without year effects', () => {
        expect(
            resolveReleasePlan({
                currentVersion: '3.0.0',
                commits: [{ hash: 'a', message: 'fix: Fehler beheben.' }],
                now: '2027-01-15T12:00:00.000Z',
            }).version,
        ).toBe('3.0.1')
        expect(
            resolveReleasePlan({
                currentVersion: '3.0.1',
                commits: [{ hash: 'a', message: 'feat: Neue Funktion' }],
                now: '2027-01-15T12:00:00.000Z',
            }).version,
        ).toBe('3.1.0')
        expect(
            resolveReleasePlan({
                currentVersion: '3.1.0',
                commits: [
                    {
                        hash: 'a',
                        message: 'fix: Fehler beheben.\n\nBREAKING CHANGE: API geändert.',
                    },
                ],
            }).version,
        ).toBe('4.0.0')
        expect(
            resolveReleasePlan({
                currentVersion: '3.1.0',
                commits: [
                    { hash: 'a', message: 'fix: Fehler beheben.' },
                    { hash: 'b', message: 'feat: Neue Funktion' },
                ],
            }).version,
        ).toBe('3.2.0')
    })

    it('does not release for non-relevant commits in SemVer era', () => {
        const plan = resolveReleasePlan({
            currentVersion: '3.0.0',
            commits: [{ hash: 'a', message: 'docs: Handbuch ergänzen' }],
        })
        expect(plan.release).toBe(false)
        expect(plan.version).toBe('3.0.0')
        expect(plan.releaseType).toBeNull()
    })

    it('supports the explicit one-time transition to 3.0.0 only from CalVer', () => {
        const plan = resolveReleasePlan({
            currentVersion: '2026.26.4',
            commits: [{ hash: 'a', message: 'docs: Handbuch ergänzen' }],
            transitionToSemver: true,
        })
        expect(plan.version).toBe('3.0.0')
        expect(plan.era).toBe('semver')
        expect(plan.transitionToSemver).toBe(true)
        expect(() =>
            resolveReleasePlan({
                currentVersion: '3.0.0',
                transitionToSemver: true,
            }),
        ).toThrow('nur aus der CalVer-Ära')
    })

    it('keeps legacy CalVer behavior until the transition and ignores non-relevant commits', () => {
        const patch = resolveReleasePlan({
            currentVersion: '2026.26.3',
            commits: [{ hash: 'a', message: 'fix: Fehler beheben.' }],
            now: '2027-01-15T12:00:00.000Z',
        })
        expect(patch.version).toBe('2027.0.1')
        expect(patch.yearRollover).toBe(true)
        const minor = resolveReleasePlan({
            currentVersion: '2026.26.3',
            commits: [{ hash: 'a', message: 'feat: Neue Funktion' }],
            now: '2027-01-15T12:00:00.000Z',
        })
        expect(minor.version).toBe('2027.1.0')
        const none = resolveReleasePlan({
            currentVersion: '2026.26.3',
            commits: [{ hash: 'a', message: 'docs: Handbuch' }],
        })
        expect(none.release).toBe(false)
    })

    it('compares versions across eras and selects the latest published tag safely', () => {
        expect(compareVersions('2026.26.4', '3.0.0')).toBeLessThan(0)
        expect(compareVersions('3.0.1', '3.0.0')).toBeGreaterThan(0)
        expect(compareVersions('2027.0.1', '2026.99.99')).toBeGreaterThan(0)
        expect(
            selectLatestReleaseTag(['v2026.26.4', 'v3.0.0', 'nightly', 'v3.0.1', 'v2027.0.1']),
        ).toBe('v3.0.1')
        expect(selectLatestReleaseTag(['v2026.26.4', 'v2026.26.3', 'latest'])).toBe('v2026.26.4')
        expect(selectLatestReleaseTag(['not-a-version'])).toBeNull()
    })

    it('parses conventional headers with scopes and breaking marker', () => {
        expect(
            parseCommit({ hash: 'abc', message: 'feat(calendar)!: Neues Modell' }),
        ).toMatchObject({
            type: 'feat',
            scope: 'calendar',
            breaking: true,
            releaseRelevant: true,
        })
    })
})
