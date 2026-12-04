import { test, expect } from '@playwright/test'
import { absoluteUrl, e2eConfig, loginAsConfiguredUser } from './helpers.js'

const config = e2eConfig()

/**
 * Erzeugt eine Anmeldung vollständig über den Browser und wartet auf den Speichervorgang.
 *
 * @param {import('@playwright/test').Page} page Browser-Seite der Test-Sitzung.
 * @param {string} name Eindeutiger Nachname dieser Anmeldung.
 * @param {string|null} fixedSeat Optionaler fester Sitzplatz.
 * @returns {Promise<void>} Nichts; die Anmeldung ist nach der Antwort gespeichert.
 */
async function createBookingViaUi(page, name, fixedSeat) {
    const slug = config.serviceSlug ?? ''
    await page.goto(absoluteUrl(config, `/anmelden/${encodeURIComponent(slug)}`))
    await expect(page.locator('.booking-editor-form')).toBeVisible()

    await page.locator('input[name="name"]').fill(name)
    await page.locator('input[name="first_name"]').fill('E2E')
    await page.locator('textarea[name="contact"]').fill('e2e@example.invalid')
    await page.locator('input[name="number"]').fill('2')
    if (fixedSeat !== null) {
        await page.locator('input[name="fixed_seat"]').fill(fixedSeat)
    }

    const saved = page.waitForResponse(
        (response) =>
            response.request().method() === 'POST' && response.url().includes('/anmeldung'),
    )
    await page.getByTitle('Änderungen speichern').click()
    // Inertia antwortet auf Formular-Saves mit einem Redirect (3xx), nicht mit 2xx.
    expect((await saved).status()).toBeLessThan(400)
}

/**
 * Liest die Anmeldungen des Gottesdienstes zur Prüfung des gespeicherten Ergebnisses.
 *
 * @param {import('@playwright/test').Page} page Browser-Seite mit der angemeldeten Sitzung.
 * @returns {Promise<Array<{name?: string, id?: number, fixed_seat?: string}>>} Gespeicherte Anmeldungen.
 */
async function bookingsViaApi(page) {
    const id = config.serviceId ?? ''
    const response = await page.request.get(absoluteUrl(config, `/services/${id}/bookings`))
    if (!response.ok()) {
        throw new Error(`Anmeldungen konnten nicht gelesen werden (HTTP ${response.status()}).`)
    }
    const data = await response.json()
    return Array.isArray(data) ? data : []
}

test.describe('Sitz- und Anmeldungsverwaltung im Browser', () => {
    test.beforeEach(async ({ page }) => {
        test.skip(
            config.userId === null || config.serviceSlug === null || config.serviceId === null,
            'PLAYWRIGHT_E2E_USER_ID, PLAYWRIGHT_E2E_SERVICE_SLUG und PLAYWRIGHT_E2E_SERVICE_ID müssen gesetzt sein.',
        )
        await loginAsConfiguredUser(page, config)
    })

    test('erfasst eine Anmeldung mit automatischer Platzierung', async ({ page }) => {
        const name = `E2E-Anmeldung-${Date.now().toString(36)}`

        await createBookingViaUi(page, name, null)

        await expect
            .poll(
                async () => (await bookingsViaApi(page)).some((booking) => booking.name === name),
                { message: 'Die neue Anmeldung ist nicht in der Sitzplatzliste erschienen.' },
            )
            .toBe(true)
    })

    test('weist einer Anmeldung im Editor einen festen Sitzplatz zu', async ({ page }) => {
        const fixedSeat = process.env.PLAYWRIGHT_E2E_FIXED_SEAT?.trim() ?? ''
        test.skip(fixedSeat === '', 'PLAYWRIGHT_E2E_FIXED_SEAT ist nicht gesetzt.')
        const name = `E2E-Platzierung-${Date.now().toString(36)}`

        await createBookingViaUi(page, name, null)

        await expect
            .poll(async () => (await bookingsViaApi(page)).some((entry) => entry.name === name), {
                message: 'Die Anmeldung wurde nicht gespeichert.',
            })
            .toBe(true)
        const booking = (await bookingsViaApi(page)).find((entry) => entry.name === name)
        const bookingId = typeof booking?.id === 'number' ? String(booking.id) : ''
        test.skip(bookingId === '', 'Die Anmeldung enthält keine Kennung.')

        await page.goto(absoluteUrl(config, `/anmeldung/${encodeURIComponent(bookingId)}`))
        await page.locator('input[name="fixed_seat"]').fill(fixedSeat)
        const saved = page.waitForResponse(
            (response) =>
                ['PATCH', 'PUT'].includes(response.request().method()) &&
                response.url().includes('/anmeldung'),
        )
        await page.getByTitle('Änderungen speichern').click()
        // Inertia antwortet auf Formular-Saves mit einem Redirect (3xx), nicht mit 2xx.
        expect((await saved).status()).toBeLessThan(400)

        await expect
            .poll(
                async () => {
                    const entry = (await bookingsViaApi(page)).find((item) => item.name === name)
                    return entry?.fixed_seat === fixedSeat
                },
                { message: 'Der feste Sitzplatz wurde nicht gespeichert.' },
            )
            .toBe(true)
    })
})
