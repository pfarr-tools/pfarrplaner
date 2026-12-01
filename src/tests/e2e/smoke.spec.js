import { test, expect } from '@playwright/test'
import { e2eConfig, absoluteUrl } from './helpers.js'

const config = e2eConfig()

test.describe('Öffentliche Basisabläufe', () => {
    test('die Anmeldeseite ist ohne Seed-Daten erreichbar', async ({ page }) => {
        await page.goto(absoluteUrl(config, '/login'))

        await expect(page.locator('#loginForm')).toBeVisible()
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
    })

    test('geschützte Startseite leitet nicht angemeldete Besucher zur Anmeldung um', async ({
        page,
    }) => {
        await page.goto(absoluteUrl(config, '/'))

        await expect(page).toHaveURL(/\/login/)
    })

    test('die öffentliche Informationsseite lädt ohne JavaScript-Fehler', async ({ page }) => {
        const errors = []
        page.on('pageerror', (error) => errors.push(error.message))

        await page.goto(absoluteUrl(config, '/was-ist-der-pfarrplaner'))
        await expect(page.locator('body')).toBeVisible()
        expect(errors).toEqual([])
    })
})
