import { test, expect } from '@playwright/test'
import { absoluteUrl, e2eConfig, loginAsConfiguredUser } from './helpers.js'

const config = e2eConfig()

/** @type {string[]} Direktiven, die jede HTML-Antwort enthalten muss. */
const REQUIRED_DIRECTIVES = [
    "default-src 'self'",
    "base-uri 'self'",
    "form-action 'self'",
    "frame-ancestors 'self'",
    "object-src 'none'",
    "script-src 'self'",
    "style-src 'self'",
    "style-src-attr 'unsafe-inline'",
    "img-src 'self' data: blob:",
    "font-src 'self' data:",
    "connect-src 'self'",
    "frame-src 'self'",
    "media-src 'self' data: blob:",
    "worker-src 'self' blob:",
    'report-uri /csp-report',
]

/**
 * Liest die vollständige CSP aus einer Antwort, unabhängig vom Ausgabemodus.
 *
 * Die Proxy-Schicht setzt zusätzlich eine erzwingende Minimalpolicy nur für
 * `frame-ancestors`; sie enthält kein `default-src` und wird daher nicht mit
 * der vollständigen Policy der Anwendung verwechselt.
 *
 * @param {import('@playwright/test').Response} response HTML-Antwort der Testinstanz.
 * @returns {{ policy: string, enforced: boolean }|null} Gefundene Policy und Modus.
 */
function fullCsp(response) {
    const headers = response.headers()
    const enforced = headers['content-security-policy']
    if (typeof enforced === 'string' && enforced.includes('default-src')) {
        return { policy: enforced, enforced: true }
    }

    const reportOnly = headers['content-security-policy-report-only']
    if (typeof reportOnly === 'string') {
        return { policy: reportOnly, enforced: false }
    }

    return null
}

test.describe('Content Security Policy im Browser', () => {
    test('die Anmeldeseite liefert die vollständige Policy ohne Wildcards', async ({ page }) => {
        const response = await page.goto(absoluteUrl(config, '/login'))
        expect(response).not.toBeNull()
        expect(response?.ok()).toBe(true)

        const csp = fullCsp(/** @type {import('@playwright/test').Response} */ (response))
        expect(csp, 'Die HTML-Antwort enthält keine vollständige CSP.').not.toBeNull()
        for (const directive of REQUIRED_DIRECTIVES) {
            expect(csp?.policy).toContain(directive)
        }
        expect(csp?.policy).not.toContain('*')
        expect(csp?.policy).not.toContain("script-src 'self' 'unsafe-inline'")
    })

    test('Anmeldung und Kernansicht funktionieren unter der CSP', async ({ page }) => {
        test.skip(config.userId === null, 'PLAYWRIGHT_E2E_USER_ID ist nicht gesetzt.')

        /** @type {string[]} JavaScript-Fehler der während des Ablaufs geladenen Seiten. */
        const pageErrors = []
        /** @type {string[]} CSP-Meldungen der Browser-Konsole. */
        const cspMessages = []
        page.on('pageerror', (error) => pageErrors.push(error.message))
        page.on('console', (message) => {
            if (message.text().includes('Content Security Policy')) {
                cspMessages.push(message.text())
            }
        })

        const loginResponse = await page.goto(absoluteUrl(config, '/login'))
        expect(loginResponse?.ok()).toBe(true)
        await expect(page.locator('#loginForm')).toBeVisible()

        const csp = fullCsp(/** @type {import('@playwright/test').Response} */ (loginResponse))
        expect(csp, 'Die Anmeldeseite enthält keine vollständige CSP.').not.toBeNull()

        await loginAsConfiguredUser(page, config)

        await expect(page.locator('#app')).toBeVisible()
        expect(await page.evaluate(() => window.Laravel?.loggedIn)).toBe(true)
        expect(await page.evaluate(() => typeof window.axios)).toBe('function')
        expect(await page.evaluate(() => typeof window.moment)).toBe('function')
        expect(pageErrors).toEqual([])

        // Im Report-Only-Modus sind Meldungen erwartet und nicht blockierend.
        // Sobald die Policy erzwungen wird, darf die Anmeldung keine Verstöße mehr erzeugen.
        if (csp?.enforced === true) {
            expect(cspMessages, 'Die erzwingende CSP blockiert Ressourcen beim Anmelden.').toEqual(
                [],
            )
        }
    })
})
