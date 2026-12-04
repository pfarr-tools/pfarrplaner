import { test, expect } from '@playwright/test'
import { absoluteUrl, e2eConfig, loginAsConfiguredUser } from './helpers.js'

const config = e2eConfig()

/**
 * Misst horizontales Überlaufen der aktuellen Seite in CSS-Pixeln.
 *
 * @param {import('@playwright/test').Page} page Zu prüfende Browser-Seite.
 * @returns {Promise<number>} Differenz zwischen Dokument- und Viewport-Breite.
 */
async function horizontalOverflow(page) {
    return page.evaluate(
        () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    )
}

test.describe('Mobile Bildschirmgröße', () => {
    test('Anmeldeseite bleibt ohne horizontales Scrollen bedienbar', async ({ page }) => {
        await page.goto(absoluteUrl(config, '/login'))
        await expect(page.locator('#loginForm')).toBeVisible()
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
        expect(await horizontalOverflow(page)).toBeLessThanOrEqual(1)
    })

    test('externe Opfereingabe bleibt auf dem Smartphone bedienbar', async ({ page }) => {
        test.skip(config.offeringsUrl === null, 'PLAYWRIGHT_E2E_OFFERINGS_URL ist nicht gesetzt.')

        await page.goto(config.offeringsUrl ?? '')
        await expect(page.locator('[data-testid="service-selection-view"]')).toBeVisible()
        await page.locator('[data-testid="service-selector"]').first().click()

        await expect(page.locator('[data-testid="offering-amount"]')).toBeVisible()
        await expect(page.locator('[data-testid="save-offering"]')).toBeVisible()
        expect(await horizontalOverflow(page)).toBeLessThanOrEqual(1)
    })

    test('angemeldete Startseite bleibt auf dem Smartphone bedienbar', async ({ page }) => {
        test.skip(config.userId === null, 'PLAYWRIGHT_E2E_USER_ID ist nicht gesetzt.')

        await loginAsConfiguredUser(page, config)
        await expect(page.locator('#app')).toBeVisible()
        expect(await horizontalOverflow(page)).toBeLessThanOrEqual(1)
    })
})
