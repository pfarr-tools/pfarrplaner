'use strict'

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

/**
 * Calendar time zone used to decide whether a legacy CalVer release starts a new year.
 *
 * @type {string}
 */
const RELEASE_TIME_ZONE = 'Europe/Berlin'

/** @type {RegExp} Legacy annual versioning `YYYY.MINOR.PATCH`. */
const CALVER_PATTERN = /^(\d{4})\.(\d+)\.(\d+)$/

/** @type {RegExp} Semantic versioning `MAJOR.MINOR.PATCH`. */
const SEMVER_PATTERN = /^(\d+)\.(\d+)\.(\d+)$/

/** @type {RegExp} Conventional Commit header. */
const CONVENTIONAL_PATTERN = /^([A-Za-z]+)(?:\([^)]*\))?(!)?: (.+)$/

/** @type {RegExp} Breaking-change footer. */
const BREAKING_FOOTER_PATTERN = /^BREAKING[ -]CHANGE:\s*(.+)$/m

/** @type {Intl.DateTimeFormat} */
const berlinYearFormatter = new Intl.DateTimeFormat('en-US', {
    timeZone: RELEASE_TIME_ZONE,
    year: 'numeric',
})

/**
 * Determines the calendar year of an instant in `Europe/Berlin`.
 *
 * @param {Date | string | number} [now] Release instant, defaults to the current time
 * @returns {number} Four-digit calendar year
 * @throws {Error} If the instant is invalid
 */
function calendarYearInBerlin(now = new Date()) {
    const date = now instanceof Date ? now : new Date(now)
    if (Number.isNaN(date.getTime())) {
        throw new Error('Ungültiges Release-Datum für die Jahresbestimmung.')
    }
    const part = berlinYearFormatter.formatToParts(date).find((entry) => entry.type === 'year')
    if (!part) {
        throw new Error('Kalenderjahr konnte nicht in Europe/Berlin bestimmt werden.')
    }
    return Number(part.value)
}

/**
 * Formats a date as ISO calendar day in Europe/Berlin.
 *
 * @param {Date | string | number} [now] Release instant
 * @returns {string} YYYY-MM-DD
 */
function releaseDateInBerlin(now = new Date()) {
    const date = now instanceof Date ? now : new Date(now)
    if (Number.isNaN(date.getTime())) {
        throw new Error('Ungültiges Release-Datum.')
    }
    const formatter = new Intl.DateTimeFormat('sv-SE', {
        timeZone: RELEASE_TIME_ZONE,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    })
    return formatter.format(date)
}

/**
 * Parses a legacy CalVer version.
 *
 * @param {string} version Version in the form `YYYY.MINOR.PATCH`
 * @returns {{year: number, minor: number, patch: number}} Parsed parts
 */
function parseCalVer(version) {
    const match = CALVER_PATTERN.exec(String(version))
    if (!match) {
        throw new Error(`Ungültige Pfarrplaner-Version "${version}" (erwartet: YYYY.MINOR.PATCH).`)
    }
    return { year: Number(match[1]), minor: Number(match[2]), patch: Number(match[3]) }
}

/**
 * Parses a semantic version.
 *
 * @param {string} version Version in the form `MAJOR.MINOR.PATCH`
 * @returns {{major: number, minor: number, patch: number}} Parsed parts
 */
function parseSemVer(version) {
    const match = SEMVER_PATTERN.exec(String(version))
    if (!match) {
        throw new Error(`Ungültige semantische Version "${version}" (erwartet: MAJOR.MINOR.PATCH).`)
    }
    return { major: Number(match[1]), minor: Number(match[2]), patch: Number(match[3]) }
}

/**
 * Parses either the legacy CalVer or SemVer versioning era.
 *
 * @param {string} version Version string
 * @returns {{era: 'calver', year: number, major: number, minor: number, patch: number} | {era: 'semver', major: number, minor: number, patch: number}} Parsed version
 */
function parseVersion(version) {
    const raw = String(version).trim().replace(/^v/, '')
    if (CALVER_PATTERN.test(raw) && Number(raw.split('.')[0]) >= 2000) {
        const calver = parseCalVer(raw)
        return {
            era: 'calver',
            year: calver.year,
            major: calver.year,
            minor: calver.minor,
            patch: calver.patch,
        }
    }
    const semver = parseSemVer(raw)
    return { era: 'semver', ...semver }
}

/**
 * Normalizes commit inputs to `{hash, message}` objects.
 *
 * @param {string | Array<string | {hash?: string, message: string}>} commits Commit log or list
 * @returns {Array<{hash: string, message: string}>} Normalized commits
 */
function normalizeCommits(commits) {
    const list = Array.isArray(commits) ? commits : String(commits).split(/\n(?=[0-9a-f]{4,}\s+|$)/)
    const result = []
    for (const item of list) {
        if (typeof item === 'string') {
            const normalized = item.replace(/^[0-9a-f]{4,}\s+/, '')
            result.push({ hash: '', message: normalized })
        } else if (item && typeof item === 'object' && typeof item.message === 'string') {
            result.push({ hash: String(item.hash ?? ''), message: item.message })
        }
    }
    return result
}

/**
 * Parses a Conventional Commit message.
 *
 * @param {{hash?: string, message: string} | string} input Commit
 * @returns {{hash: string, type: string | null, scope: string, subject: string, breaking: boolean, releaseRelevant: boolean, notes: string[]}} Parsed commit
 */
function parseCommit(input) {
    const commit = typeof input === 'string' ? { hash: '', message: input } : input
    const message = String(commit.message ?? '').replace(/\r\n/g, '\n')
    const lines = message.split('\n')
    const header = String(lines[0] ?? '').trim()
    const body = lines.slice(1).join('\n')
    const match = CONVENTIONAL_PATTERN.exec(header)
    if (!match) {
        return {
            hash: String(commit.hash ?? ''),
            type: null,
            scope: '',
            subject: header,
            breaking: false,
            releaseRelevant: false,
            notes: [],
        }
    }
    const type = match[1].toLowerCase()
    const bang = match[2] === '!'
    const subject = match[3].trim()
    const notes = []
    const footerMatch = BREAKING_FOOTER_PATTERN.exec(body)
    if (footerMatch) notes.push(footerMatch[1].trim())
    if (type === 'revert' || (type === 'chore' && /^chore\(release\):/.test(header))) {
        return {
            hash: String(commit.hash ?? ''),
            type,
            scope: '',
            subject,
            breaking: false,
            releaseRelevant: false,
            notes: [],
        }
    }
    const breaking = bang || notes.length > 0
    const releaseRelevant = breaking || type === 'feat' || type === 'fix' || type === 'perf'
    const scopeMatch = /^[A-Za-z]+\(([^)]*)\)/.exec(header)
    return {
        hash: String(commit.hash ?? ''),
        type,
        scope: scopeMatch ? scopeMatch[1] : '',
        subject,
        breaking,
        releaseRelevant,
        notes,
    }
}

/**
 * Determines the highest required SemVer release type from commits.
 *
 * @param {string | Array<string | {hash?: string, message: string}>} commits Commit log or messages
 * @returns {'major' | 'minor' | 'patch' | null} Release type or null when no release is required
 */
function determineReleaseType(commits) {
    let level = 0
    for (const commit of normalizeCommits(commits)) {
        const parsed = parseCommit(commit)
        if (!parsed.releaseRelevant) continue
        if (parsed.breaking) return 'major'
        if (parsed.type === 'feat') level = Math.max(level, 2)
        else if (parsed.type === 'fix' || parsed.type === 'perf') level = Math.max(level, 1)
    }
    if (level === 2) return 'minor'
    if (level === 1) return 'patch'
    return null
}

/**
 * Legacy-compatible automatic type helper used by pre-SemVer tests.
 *
 * @param {string | Array<string>} commitLog Commit lines
 * @returns {'minor' | 'patch'} Legacy automatic type
 */
function determineAutomaticReleaseType(commitLog) {
    return determineReleaseType(commitLog) === 'minor' ? 'minor' : 'patch'
}

/**
 * Compares two version strings across eras. SemVer era releases always sort after legacy CalVer releases.
 *
 * @param {string} left Version A
 * @param {string} right Version B
 * @returns {number} Comparison result
 */
function compareVersions(left, right) {
    const a = parseVersion(left)
    const b = parseVersion(right)
    const rank = { calver: 0, semver: 1 }
    if (rank[a.era] !== rank[b.era]) return rank[a.era] - rank[b.era]
    if (a.era === 'calver' && b.era === 'calver') {
        if (a.year !== b.year) return a.year - b.year
        if (a.minor !== b.minor) return a.minor - b.minor
        return a.patch - b.patch
    }
    if (a.major !== b.major) return a.major - b.major
    if (a.minor !== b.minor) return a.minor - b.minor
    return a.patch - b.patch
}

/**
 * Selects the latest published release tag across both versioning eras.
 *
 * @param {string[]} tags Git tags
 * @returns {string | null} Latest valid tag with leading `v`, or null
 */
function selectLatestReleaseTag(tags) {
    const valid = []
    for (const tag of tags) {
        const raw = String(tag).replace(/^v/, '')
        try {
            parseVersion(raw)
            valid.push({ tag: String(tag).startsWith('v') ? String(tag) : `v${raw}`, raw })
        } catch {
            // Ignore non-release tags.
        }
    }
    valid.sort((a, b) => compareVersions(a.raw, b.raw))
    return valid.length > 0 ? valid[valid.length - 1].tag : null
}

/**
 * Calculates the next release plan.
 *
 * In the legacy CalVer era the automatic type follows feature/patch detection and
 * retains the Europe/Berlin year rollover. Setting `transitionToSemver` is the
 * documented one-time migration to `3.0.0`. In the SemVer era only commits
 * determine the next version; when no release-relevant commit exists,
 * `release` is false and no version changes.
 *
 * @param {object} options Plan inputs
 * @param {string} options.currentVersion Current package version
 * @param {string | Array<string | {hash?: string, message: string}>} [options.commits] Commits since the last release
 * @param {string | Array<string>} [options.commitLog] Legacy commit log input
 * @param {Date | string | number} [options.now] Release instant
 * @param {boolean} [options.transitionToSemver] One-time explicit transition to 3.0.0
 * @returns {object} Release plan
 */
function resolveReleasePlan({
    currentVersion,
    commits = null,
    commitLog = '',
    now = new Date(),
    transitionToSemver = false,
}) {
    const current = parseVersion(currentVersion)
    const inputCommits = commits ?? commitLog
    const releaseType = determineReleaseType(inputCommits)

    if (current.era === 'calver') {
        if (transitionToSemver) {
            return {
                currentVersion: String(currentVersion),
                version: '3.0.0',
                releaseType: 'major',
                release: true,
                era: 'semver',
                transitionToSemver: true,
                yearRollover: false,
                calendarYear: calendarYearInBerlin(now),
                baseVersion: '3.0.0',
                releaseNotes: buildReleaseNotes(inputCommits, '3.0.0'),
            }
        }
        if (releaseType === null) {
            return {
                currentVersion: String(currentVersion),
                version: String(currentVersion),
                releaseType: null,
                release: false,
                era: 'calver',
                transitionToSemver: false,
                yearRollover: false,
                calendarYear: calendarYearInBerlin(now),
                baseVersion: String(currentVersion),
                releaseNotes: '',
            }
        }
        const calendarYear = calendarYearInBerlin(now)
        const yearRollover = calendarYear > current.year
        const base = yearRollover
            ? { year: calendarYear, minor: 0, patch: 0 }
            : { year: current.year, minor: current.minor, patch: current.patch }
        const legacyType = releaseType === 'minor' ? 'minor' : 'patch'
        const next =
            legacyType === 'minor'
                ? { year: base.year, minor: base.minor + 1, patch: 0 }
                : { year: base.year, minor: base.minor, patch: base.patch + 1 }
        const version = `${next.year}.${next.minor}.${next.patch}`
        return {
            currentVersion: String(currentVersion),
            version,
            releaseType: legacyType,
            detectedReleaseType: releaseType,
            release: true,
            era: 'calver',
            transitionToSemver: false,
            yearRollover,
            calendarYear,
            baseVersion: `${base.year}.0.0`,
            releaseNotes: buildReleaseNotes(inputCommits, version),
        }
    }

    if (transitionToSemver) {
        throw new Error('Der Übergang auf SemVer ist nur aus der CalVer-Ära möglich.')
    }
    if (releaseType === null) {
        return {
            currentVersion: String(currentVersion),
            version: String(currentVersion),
            releaseType: null,
            release: false,
            era: 'semver',
            yearRollover: false,
            calendarYear: calendarYearInBerlin(now),
            baseVersion: String(currentVersion),
            releaseNotes: '',
        }
    }
    let next
    if (releaseType === 'major') next = { major: current.major + 1, minor: 0, patch: 0 }
    else if (releaseType === 'minor')
        next = { major: current.major, minor: current.minor + 1, patch: 0 }
    else next = { major: current.major, minor: current.minor, patch: current.patch + 1 }
    const version = `${next.major}.${next.minor}.${next.patch}`
    return {
        currentVersion: String(currentVersion),
        version,
        releaseType,
        detectedReleaseType: releaseType,
        release: true,
        era: 'semver',
        transitionToSemver: false,
        yearRollover: false,
        calendarYear: calendarYearInBerlin(now),
        baseVersion: String(currentVersion),
        releaseNotes: buildReleaseNotes(inputCommits, version),
    }
}

/**
 * Builds German release notes from conventional commits.
 *
 * @param {string | Array<string | {hash?: string, message: string}>} commits Commits
 * @param {string} version Target version
 * @returns {string} Markdown bullet list
 */
function buildReleaseNotes(commits, version) {
    const groups = { breaking: [], features: [], fixes: [], performance: [] }
    for (const commit of normalizeCommits(commits)) {
        const parsed = parseCommit(commit)
        if (!parsed.releaseRelevant) continue
        const prefix = parsed.scope ? `**${parsed.scope}:** ` : ''
        const reference = parsed.hash
            ? ` ([${parsed.hash.slice(0, 7)}](https://github.com/pfarr-tools/pfarrplaner/commit/${parsed.hash}))`
            : ''
        const line = `* ${prefix}${parsed.subject}${reference}`
        if (parsed.breaking) groups.breaking.push(line)
        if (parsed.type === 'feat') groups.features.push(line)
        if (parsed.type === 'fix') groups.fixes.push(line)
        if (parsed.type === 'perf') groups.performance.push(line)
    }
    const sections = [
        ['Breaking Changes', groups.breaking],
        ['Features', groups.features],
        ['Bug Fixes', groups.fixes],
        ['Performance', groups.performance],
    ]
    const lines = []
    for (const [title, entries] of sections) {
        if (entries.length === 0) continue
        lines.push(`### ${title}`, '', ...entries, '')
    }
    if (lines.length === 0) {
        lines.push(`* Release ${version}`, '')
    }
    return lines.join('\n').trimEnd()
}

module.exports = {
    RELEASE_TIME_ZONE,
    buildReleaseNotes,
    calendarYearInBerlin,
    compareVersions,
    determineAutomaticReleaseType,
    determineReleaseType,
    parseCalVer,
    parseCommit,
    parseSemVer,
    parseVersion,
    releaseDateInBerlin,
    resolveReleasePlan,
    selectLatestReleaseTag,
}
