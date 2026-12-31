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
const { resolveReleasePlan } = require('./release-version')

const packagePath = path.resolve(__dirname, '..', 'package.json')
const repositoryRoot = execSync('git rev-parse --show-toplevel', { encoding: 'utf8' }).trim()
const pkg = JSON.parse(fs.readFileSync(packagePath, 'utf8'))

// Parse CLI args: positional "major|minor|patch" or --release-as <type>
const args = process.argv.slice(2)
let forcedType = null
for (let i = 0; i < args.length; i++) {
    if (args[i] === '--release-as' && args[i + 1]) {
        forcedType = args[++i]
        break
    }
    if (['major', 'minor', 'patch'].includes(args[i])) {
        forcedType = args[i]
        break
    }
}

/**
 * Reads recent commit subjects for automatic release type detection.
 *
 * @returns {string} Git log lines since the latest tag, or all commits if no tag exists
 */
function readCommitLog() {
    let lastTag = ''
    try {
        lastTag = execSync('git describe --tags --abbrev=0', { encoding: 'utf8' }).trim()
    } catch {
        // No tags yet — scan all commits
    }

    const range = lastTag ? `${lastTag}..HEAD` : 'HEAD'
    try {
        return execSync(`git log ${range} --oneline`, { encoding: 'utf8' })
    } catch {
        // Empty range is fine
        return ''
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
 * Verifies that standard-version updated all release manifests consistently.
 *
 * @param {string} version Expected release version
 * @returns {void}
 * @throws {Error} If package metadata or the changelog does not match the release version
 */
function assertReleaseFilesConsistent(version) {
    const updatedPackage = JSON.parse(fs.readFileSync(packagePath, 'utf8'))
    if (updatedPackage.version !== version) {
        throw new Error(
            `package.json enthält ${updatedPackage.version} statt der erwarteten Version ${version}.`,
        )
    }

    const lockPath = path.resolve(repositoryRoot, 'src', 'package-lock.json')
    if (fs.existsSync(lockPath)) {
        const lock = JSON.parse(fs.readFileSync(lockPath, 'utf8'))
        if (lock.version !== version || lock.packages?.['']?.version !== version) {
            throw new Error(
                `Die Root-Versionen in package-lock.json stimmen nicht mit ${version} überein.`,
            )
        }
    }

    const changelogPath = path.resolve(repositoryRoot, 'src', 'CHANGELOG.md')
    if (fs.existsSync(changelogPath)) {
        const changelog = fs.readFileSync(changelogPath, 'utf8')
        const versionPattern = new RegExp(`^#{2,3} \\[${version.replace(/\./g, '\\.')}\\]\\(`, 'm')
        const comparePattern = new RegExp(`\\.\\.\\.v${version.replace(/\./g, '\\.')}\\)`)
        if (!versionPattern.test(changelog) || !comparePattern.test(changelog)) {
            throw new Error(
                `CHANGELOG.md enthält keinen vollständigen Release-Eintrag mit Vergleichslink für ${version}.`,
            )
        }
    }
}

/**
 * Stage the given paths if they exist in the working tree.
 *
 * @param {string[]} paths Paths to stage
 * @returns {void}
 */
function gitAddExisting(paths) {
    const existingPaths = paths.filter((target) =>
        fs.existsSync(path.resolve(repositoryRoot, target)),
    )

    if (existingPaths.length === 0) {
        return
    }

    execSync(`git -C "${repositoryRoot}" add -- ${existingPaths.join(' ')}`, { stdio: 'inherit' })
}

let plan
try {
    const commitLog = forcedType ? '' : readCommitLog()
    if (forcedType) {
        console.log(`Forced release type: ${forcedType}`)
    }
    plan = resolveReleasePlan({
        currentVersion: pkg.version,
        requestedType: forcedType,
        now: resolveReleaseNow(),
        commitLog,
    })
} catch (error) {
    console.error(error.message)
    process.exit(1)
}

console.log(
    `Determined release type: ${plan.releaseType}${plan.yearRollover ? ` (new year ${plan.calendarYear})` : ''}`,
)
console.log(`Determined release version: ${plan.version}`)

try {
    execSync(`npx standard-version --release-as ${plan.version} --skip.commit --skip.tag`, {
        stdio: 'inherit',
    })
} catch (err) {
    process.exit(err.status ?? 1)
}

try {
    assertReleaseFilesConsistent(plan.version)
} catch (error) {
    console.error(error.message)
    process.exit(1)
}

const newPkg = JSON.parse(fs.readFileSync(packagePath, 'utf8'))
const releaseMessage = `chore(release): ${newPkg.version}`

try {
    gitAddExisting([
        'src/CHANGELOG.md',
        'src/package.json',
        'src/package-lock.json',
        'src/npm-shrinkwrap.json',
    ])
    execSync(`git commit -m "${releaseMessage}"`, { stdio: 'inherit' })
} catch (err) {
    process.exit(err.status ?? 1)
}
