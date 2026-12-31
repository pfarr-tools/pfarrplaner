'use strict'

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

/**
 * Calendar time zone used to decide whether a release starts a new year.
 *
 * @type {string}
 */
const RELEASE_TIME_ZONE = 'Europe/Berlin'

/**
 * Pattern for the Pfarrplaner CalVer scheme `YYYY.MINOR.PATCH`.
 *
 * @type {RegExp}
 */
const VERSION_PATTERN = /^(\d{4})\.(\d+)\.(\d+)$/

/**
 * Formatter used to read the calendar year in `Europe/Berlin`.
 *
 * @type {Intl.DateTimeFormat}
 */
const berlinYearFormatter = new Intl.DateTimeFormat('en-US', {
    timeZone: RELEASE_TIME_ZONE,
    year: 'numeric',
})

/**
 * Parses a Pfarrplaner CalVer version string into its numeric parts.
 *
 * @param {string} version Version in the form `YYYY.MINOR.PATCH`
 * @returns {{year: number, minor: number, patch: number}} Parsed version parts
 * @throws {Error} If the version does not follow `YYYY.MINOR.PATCH`
 */
function parseCalVer(version) {
    const match = VERSION_PATTERN.exec(String(version))
    if (!match) {
        throw new Error(`Ungültige Pfarrplaner-Version "${version}" (erwartet: YYYY.MINOR.PATCH).`)
    }

    return {
        year: Number(match[1]),
        minor: Number(match[2]),
        patch: Number(match[3]),
    }
}

/**
 * Determines the calendar year of an instant in `Europe/Berlin`.
 *
 * @param {Date | string | number} [now] Release instant, defaults to the current time
 * @returns {number} Four-digit calendar year in `Europe/Berlin`
 * @throws {Error} If the supplied instant is invalid
 */
function calendarYearInBerlin(now = new Date()) {
    const date = now instanceof Date ? now : new Date(now)
    if (Number.isNaN(date.getTime())) {
        throw new Error('Ungültiges Release-Datum für die Jahresbestimmung.')
    }

    const yearPart = berlinYearFormatter.formatToParts(date).find((part) => part.type === 'year')
    if (!yearPart) {
        throw new Error('Kalenderjahr konnte nicht in Europe/Berlin bestimmt werden.')
    }

    return Number(yearPart.value)
}

/**
 * Derives the automatic release type from commit lines.
 *
 * A `feat` commit selects a minor release; all other changes select a patch
 * release. The year boundary is intentionally not part of this decision.
 *
 * @param {string | string[]} commitLog Git log lines or commit messages
 * @returns {'minor' | 'patch'} Automatic release type
 */
function determineAutomaticReleaseType(commitLog) {
    const lines = Array.isArray(commitLog) ? commitLog : String(commitLog).split('\n')
    const hasFeature = lines.some((line) => {
        const subject = line.replace(/^[0-9a-f]{4,}\s+/, '').trim()
        return /^feat(?:\(.+?\))?:/.test(subject)
    })

    return hasFeature ? 'minor' : 'patch'
}

/**
 * Resolves the next Pfarrplaner version from the current version, release type,
 * release instant, and optional commit log.
 *
 * A release in a later calendar year (Europe/Berlin) first establishes the
 * unversioned basis `YYYY.0.0` and then applies the actual minor or patch step.
 * The intermediate basis is never returned as a release version. The explicit
 * `major` option is rejected so it cannot create an artificial future year.
 *
 * @param {object} options Resolution inputs
 * @param {string} options.currentVersion Current version from `package.json`
 * @param {'major' | 'minor' | 'patch' | null | undefined} [options.requestedType] Explicit release type; omit or null for automatic detection
 * @param {Date | string | number} [options.now] Release instant, defaults to the current time
 * @param {string | string[]} [options.commitLog] Git log lines used for automatic detection
 * @returns {{currentVersion: string, version: string, releaseType: 'minor' | 'patch', yearRollover: boolean, calendarYear: number, baseVersion: string}} Calculated release plan
 * @throws {Error} If the version, date, or release type is invalid or `major` is requested
 */
function resolveReleasePlan({
    currentVersion,
    requestedType = null,
    now = new Date(),
    commitLog = '',
}) {
    if (requestedType === 'major') {
        throw new Error(
            'Der Release-Typ major wird im Übergangsschema YYYY.MINOR.PATCH nicht unterstützt, ' +
                'weil er ein künstliches zukünftiges Kalenderjahr erzeugen würde. ' +
                'Verwende minor oder patch; ein Jahreswechsel wird durch das Release-Datum bestimmt.',
        )
    }

    if (requestedType !== null && requestedType !== undefined) {
        if (requestedType !== 'minor' && requestedType !== 'patch') {
            throw new Error(`Unbekannter Release-Typ "${requestedType}" (erlaubt: minor, patch).`)
        }
    }

    const current = parseCalVer(currentVersion)
    const calendarYear = calendarYearInBerlin(now)
    if (current.year > calendarYear) {
        throw new Error(
            `Die aktuelle Version ${currentVersion} liegt im Kalenderjahr ${current.year}, ` +
                `das nach dem Release-Datum (${calendarYear}) noch nicht begonnen hat.`,
        )
    }

    const releaseType = requestedType ?? determineAutomaticReleaseType(commitLog)
    const yearRollover = calendarYear > current.year
    const base = yearRollover
        ? { year: calendarYear, minor: 0, patch: 0 }
        : { year: current.year, minor: current.minor, patch: current.patch }

    const next =
        releaseType === 'minor'
            ? { year: base.year, minor: base.minor + 1, patch: 0 }
            : { year: base.year, minor: base.minor, patch: base.patch + 1 }

    return {
        currentVersion: `${current.year}.${current.minor}.${current.patch}`,
        version: `${next.year}.${next.minor}.${next.patch}`,
        releaseType,
        yearRollover,
        calendarYear,
        baseVersion: `${base.year}.0.0`,
    }
}

module.exports = {
    RELEASE_TIME_ZONE,
    calendarYearInBerlin,
    determineAutomaticReleaseType,
    parseCalVer,
    resolveReleasePlan,
}
