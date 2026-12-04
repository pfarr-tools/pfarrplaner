import { test, expect } from '@playwright/test'
import AxeBuilder from '@axe-core/playwright'
import { absoluteUrl, e2eConfig, loginAsConfiguredUser } from './helpers.js'

const config = e2eConfig()

/**
 * Bewusst dokumentierte Altlast der laufenden Seite.
 *
 * `src/quality/a11y-baseline.txt` ist eine statische Liste für Template-Prüfungen
 * und wird hier absichtlich nicht gelesen: Sie darf neue, im Browser sichtbare
 * Verstöße nicht unterdrücken. Ein Eintrag in dieser Liste ist nur mit konkreter
 * Regel, konkretem Selektor und Begründung zulässig und ist vor dem Merge im
 * technischen Handbuch zu dokumentieren. Aktuell sind keine Altlasten auf den
 * geprüften Seiten freigegeben.
 *
 * @typedef {Object} KnownViolation
 * @property {string} rule Regelkennung von axe-core.
 * @property {string} selector Betroffener Zielselektor.
 * @property {string} reason Nachvollziehbare Begründung der Altlast.
 */

/** @type {KnownViolation[]} */
const KNOWN_VIOLATIONS = []

/**
 * Führt eine echte axe-Analyse aus und meldet nur nicht dokumentierte Verstöße.
 *
 * @param {import('@playwright/test').Page} page Zu prüfende Seite.
 * @param {string} label Lesbare Bezeichnung der Seite für Fehlermeldungen.
 * @returns {Promise<string[]>} Beschreibungen unbekannter Verstöße.
 */
async function unexpectedViolations(page, label) {
    const results = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
        .analyze()

    return results.violations
        .filter((violation) => !isKnownViolation(violation))
        .map((violation) => {
            const targets = violation.nodes.map((node) => node.target.join(' | ')).join(', ')
            return `${label}: ${violation.id} (${violation.impact ?? 'ohne Stufe'}) – ${violation.help} [${targets}]`
        })
}

/**
 * Prüft, ob ein Verstoß exakt als Altlast dokumentiert ist.
 *
 * @param {import('axe-core').Violation} violation Gefundener axe-Verstoß.
 * @returns {boolean} `true`, wenn Regel und Selektor ausdrücklich freigegeben sind.
 */
function isKnownViolation(violation) {
    return KNOWN_VIOLATIONS.some(
        (known) =>
            known.rule === violation.id &&
            violation.nodes.some((node) => node.target.includes(known.selector)),
    )
}

test.describe('Barrierefreiheit im Browser', () => {
    test('öffentliche Anmeldeseite ist frei von neuen axe-Verstößen', async ({ page }) => {
        await page.goto(absoluteUrl(config, '/login'))
        await expect(page.locator('#loginForm')).toBeVisible()

        expect(await unexpectedViolations(page, 'Anmeldeseite')).toEqual([])
    })

    test('öffentliche Informationsseite ist frei von neuen axe-Verstößen', async ({ page }) => {
        await page.goto(absoluteUrl(config, '/was-ist-der-pfarrplaner'))
        await expect(page.locator('body')).toBeVisible()

        expect(await unexpectedViolations(page, 'Informationsseite')).toEqual([])
    })

    test('externe Opfereingabe ist frei von neuen axe-Verstößen', async ({ page }) => {
        test.skip(config.offeringsUrl === null, 'PLAYWRIGHT_E2E_OFFERINGS_URL ist nicht gesetzt.')

        await page.goto(config.offeringsUrl ?? '')
        await expect(page.locator('[data-testid="service-selection-view"]')).toBeVisible()

        expect(await unexpectedViolations(page, 'Opfereingabe')).toEqual([])
    })

    test('angemeldete Startseite ist frei von neuen axe-Verstößen', async ({ page }) => {
        test.skip(config.userId === null, 'PLAYWRIGHT_E2E_USER_ID ist nicht gesetzt.')

        await loginAsConfiguredUser(page, config)
        await expect(page.locator('#app')).toBeVisible()

        expect(await unexpectedViolations(page, 'Startseite')).toEqual([])
    })
})
