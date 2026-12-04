import { test, expect } from '@playwright/test'
import { e2eConfig } from './helpers.js'

const config = e2eConfig()

test.describe('Externe Opfereingabe im Browser', () => {
    test('erfasst ein Opfer über die signierte öffentliche URL', async ({ page }) => {
        test.skip(config.offeringsUrl === null, 'PLAYWRIGHT_E2E_OFFERINGS_URL ist nicht gesetzt.')

        await page.goto(config.offeringsUrl ?? '')
        await expect(page.locator('[data-testid="service-selection-view"]')).toBeVisible()

        const services = page.locator('[data-testid="service-selector"]')
        await expect(services.first()).toBeVisible()
        await services.first().click()

        await expect(page.locator('[data-testid="offering-entry-view"]')).toBeVisible()
        await page.locator('[data-testid="offering-amount"]').fill('12,50')
        await page.locator('#offerings-counter1').fill('E2E')
        await page.locator('#offerings-counter2').fill('Test')

        if ((await page.locator('[data-testid="signature-field"]').count()) > 0) {
            test.skip(
                true,
                'Elektronische Unterschriften werden in diesem E2E-Test nicht gezeichnet.',
            )
        }

        const saved = page.waitForResponse(
            (response) =>
                response.request().method() === 'POST' && response.url().includes('/opfer/'),
        )
        await page.locator('[data-testid="save-offering"]').click()
        expect((await saved).status()).toBeLessThan(400)
        await expect(page.locator('[data-testid="save-confirmation"]')).toBeVisible()

        await page.locator('[data-testid="continue-entry"]').click()
        await expect(page.locator('[data-testid="service-selection-view"]')).toBeVisible()
    })
})
