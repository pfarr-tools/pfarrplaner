#!/usr/bin/env node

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

'use strict'

const { execSync } = require('child_process')
const fs = require('fs')
const path = require('path')
const {
    releaseDateInBerlin,
    resolveReleasePlan,
    selectLatestReleaseTag,
} = require('./release-version')

const packagePath = path.resolve(__dirname, '..', 'package.json')
const lockPath = path.resolve(__dirname, '..', 'package-lock.json')
const changelogPath = path.resolve(__dirname, '..', 'CHANGELOG.md')
const repositoryRoot = execSync('git rev-parse --show-toplevel', {
    encoding: 'utf8',
    cwd: __dirname,
}).trim()
const packageJson = JSON.parse(fs.readFileSync(packagePath, 'utf8'))

/**
 * Parses CLI arguments. Only `--dry-run` is supported; manual release type
 * overrides are intentionally removed.
 *
 * @param {string[]} argv Arguments after the script name
 * @returns {{dryRun: boolean}} Parsed options
 */
function parseArgs(argv) {
    let dryRun = false
    for (const argument of argv) {
        if (argument === '--dry-run') {
            dryRun = true
            continue
        }
        if (['major', 'minor', 'patch', '--release-as'].includes(argument)) {
            throw new Error(
                'Manuelle Release-Typ-Overrides sind ab Pfarrplaner 3 entfernt. ' +
                    'Der Release-Typ wird ausschließlich aus den Commits bestimmt.',
            )
        }
        throw new Error(`Unbekannte Option: ${argument}`)
    }
    return { dryRun }
}

/**
 * Reads git tags reachable from HEAD.
 *
 * @returns {string[]} Release tags
 */
function readTags() {
    try {
        return execSync('git tag --merged HEAD', { encoding: 'utf8', cwd: repositoryRoot })
            .split('\n')
            .map((tag) => tag.trim())
            .filter((tag) => tag !== '')
    } catch {
        return []
    }
}

/**
 * Reads commit hashes and complete messages in a range.
 *
 * @param {string} range Git revision range
 * @returns {Array<{hash: string, message: string}>} Commits in chronological log order
 */
function readCommits(range) {
    try {
        const output = execSync(`git log ${range} --format=%H%x00%B%x00%x1e`, {
            encoding: 'utf8',
            cwd: repositoryRoot,
            maxBuffer: 20 * 1024 * 1024,
        })
        return output
            .split('\x1e')
            .map((chunk) => chunk.trim())
            .filter((chunk) => chunk !== '')
            .map((chunk) => {
                const [hash, message] = chunk.split('\x00')
                return { hash: (hash ?? '').trim(), message: (message ?? '').trim() }
            })
    } catch {
        return []
    }
}

/**
 * Resolves the release instant, optionally overridden for deterministic runs.
 *
 * @returns {Date} Release instant
 */
function resolveReleaseNow() {
    const override = process.env.PFARRPLANER_RELEASE_NOW
    return override ? new Date(override) : new Date()
}

/**
 * Writes a JSON file with the repository's four-space formatting.
 *
 * @param {string} filePath Target file
 * @param {unknown} data JSON data
 * @returns {void}
 */
function writeJson(filePath, data) {
    fs.writeFileSync(filePath, `${JSON.stringify(data, null, 4)}\n`, 'utf8')
}

/**
 * Builds the changelog section and inserts it before the first existing release.
 *
 * @param {string} version New version
 * @param {string} previousTag Previous release tag or null
 * @param {string} releaseDate ISO date
 * @param {string} notes Generated release notes
 * @param {string} era Versioning era
 * @returns {void}
 */
function updateChangelog(version, previousTag, releaseDate, notes, era) {
    const current = fs.readFileSync(changelogPath, 'utf8')
    const compareUrl = previousTag
        ? `https://github.com/pfarr-tools/pfarrplaner/compare/${previousTag}...v${version}`
        : `https://github.com/pfarr-tools/pfarrplaner/releases/tag/v${version}`
    const headingLevel = era === 'calver' && !version.endsWith('.0') ? '###' : '##'
    const section = `${headingLevel} [${version}](${compareUrl}) (${releaseDate})\n\n${notes}\n\n`
    const firstReleaseIndex = current.search(/^#{2,3} \[/m)
    if (firstReleaseIndex === -1) {
        fs.writeFileSync(changelogPath, `${current.trimEnd()}\n\n${section}`, 'utf8')
        return
    }
    fs.writeFileSync(
        changelogPath,
        current.slice(0, firstReleaseIndex) + section + current.slice(firstReleaseIndex),
        'utf8',
    )
}

/**
 * Verifies that all release manifests were updated consistently.
 *
 * @param {string} version Expected version
 * @returns {void}
 */
function assertReleaseFilesConsistent(version) {
    const updatedPackage = JSON.parse(fs.readFileSync(packagePath, 'utf8'))
    if (updatedPackage.version !== version) {
        throw new Error(`package.json enthält ${updatedPackage.version} statt ${version}.`)
    }
    const lock = JSON.parse(fs.readFileSync(lockPath, 'utf8'))
    if (lock.version !== version || lock.packages?.['']?.version !== version) {
        throw new Error(
            `Die Root-Versionen in package-lock.json stimmen nicht mit ${version} überein.`,
        )
    }
    const changelog = fs.readFileSync(changelogPath, 'utf8')
    const escaped = version.replace(/\./g, '\\.')
    if (
        !new RegExp(`^#{2,3} \\[${escaped}\\]\\(`, 'm').test(changelog) ||
        !changelog.includes(`...v${version})`)
    ) {
        throw new Error(`CHANGELOG.md enthält keinen vollständigen Release-Eintrag für ${version}.`)
    }
}

let options
let plan
let previousTag
let commitRange

try {
    options = parseArgs(process.argv.slice(2))
    const tags = readTags()
    previousTag = selectLatestReleaseTag(tags)
    commitRange = previousTag ? `${previousTag}..HEAD` : 'HEAD'
    const commits = readCommits(commitRange)
    const transitionToSemver = process.env.PFARRPLANER_RELEASE_SEMVER_TRANSITION === '1'
    plan = resolveReleasePlan({
        currentVersion: packageJson.version,
        commits,
        now: resolveReleaseNow(),
        transitionToSemver,
    })
    if (options.dryRun) {
        const summary = {
            dryRun: true,
            currentVersion: plan.currentVersion,
            version: plan.version,
            release: plan.release,
            releaseType: plan.releaseType,
            era: plan.era,
            transitionToSemver: plan.transitionToSemver ?? false,
            commitRange,
            previousTag,
            releaseNotes: plan.releaseNotes,
        }
        console.log(JSON.stringify(summary, null, 2))
        process.exit(0)
    }
} catch (error) {
    console.error(error.message)
    process.exit(1)
}

if (!plan.release) {
    console.log(
        'Kein Release erforderlich: keine release-relevanten Commits seit dem letzten Release.',
    )
    process.exit(0)
}

console.log(
    `Release-Typ: ${plan.releaseType}${plan.transitionToSemver ? ' (einmaliger Übergang auf SemVer)' : ''}`,
)
console.log(`Neue Version: ${plan.version}`)

try {
    const updatedPackage = JSON.parse(fs.readFileSync(packagePath, 'utf8'))
    updatedPackage.version = plan.version
    writeJson(packagePath, updatedPackage)

    const lock = JSON.parse(fs.readFileSync(lockPath, 'utf8'))
    lock.version = plan.version
    if (lock.packages && lock.packages['']) {
        lock.packages[''].version = plan.version
    }
    writeJson(lockPath, lock)

    updateChangelog(
        plan.version,
        previousTag,
        releaseDateInBerlin(resolveReleaseNow()),
        plan.releaseNotes,
        plan.era,
    )
    assertReleaseFilesConsistent(plan.version)

    const releaseMessage = `chore(release): ${plan.version}`
    execSync(
        `git -C "${repositoryRoot}" add -- src/CHANGELOG.md src/package.json src/package-lock.json`,
        { stdio: 'inherit' },
    )
    execSync(`git -C "${repositoryRoot}" commit -m "${releaseMessage}"`, { stdio: 'inherit' })
} catch (error) {
    console.error(error.message)
    process.exit(error.status ?? 1)
}
