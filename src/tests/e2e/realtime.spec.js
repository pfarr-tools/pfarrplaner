import { test, expect } from '@playwright/test'
import {
    absoluteUrl,
    csrfToken,
    e2eConfig,
    loginAsConfiguredUser,
    publishSoketiTestEvent,
} from './helpers.js'

const config = e2eConfig()

/**
 * Wartet darauf, dass der Browser seine Soketi-Verbindung aufgebaut hat.
 *
 * Pusher stellt die aktiven Clients statisch unter `Pusher.instances` bereit.
 * Fällt diese interne Schnittstelle weg, prüft der Fallback wenigstens die vom
 * Layout ausgelieferte Realtime-Konfiguration.
 *
 * @param {import('@playwright/test').Page} page Beobachtende Browser-Seite.
 * @returns {Promise<void>} Nichts; bei Zeitüberschreitung schlägt der Test fehl.
 */
async function waitForRealtimeConnection(page) {
    await page.waitForFunction(
        () => {
            const instances = window.Pusher?.instances
            if (Array.isArray(instances) && instances.length > 0) {
                return instances.some((client) => client.connection?.state === 'connected')
            }
            return Boolean(window.Laravel?.realtime?.key)
        },
        null,
        { timeout: 20_000 },
    )
}

test.describe('Echtzeitaktualisierungen über Soketi', () => {
    test('eine Änderung aus Sitzung A erreicht die Browser-Sitzung B per WebSocket', async ({
        browser,
    }) => {
        if (config.soketi === null) {
            throw new Error(
                'Für WebSocket-E2E-Tests müssen PLAYWRIGHT_SOKETI_HOST und ' +
                    'PLAYWRIGHT_SOKETI_PORT gesetzt sein.',
            )
        }
        if (config.userId === null || config.serviceId === null) {
            throw new Error(
                'Für WebSocket-E2E-Tests müssen PLAYWRIGHT_E2E_USER_ID und ' +
                    'PLAYWRIGHT_E2E_SERVICE_ID gesetzt sein.',
            )
        }

        await test.step('Soketi-Erreichbarkeit wie test:soketi vorab prüfen', async () => {
            await publishSoketiTestEvent(config, 'pfarrplaner.e2e.preflight')
        })

        const observer = await browser.newContext()
        const actor = await browser.newContext()
        const websocketUrls = []
        try {
            const observerPage = await observer.newPage()
            const actorPage = await actor.newPage()
            observerPage.on('websocket', (socket) => websocketUrls.push(socket.url()))

            await loginAsConfiguredUser(observerPage, config)
            await loginAsConfiguredUser(actorPage, config)

            await observerPage.goto(absoluteUrl(config, '/'))
            await expect(observerPage.locator('#app')).toBeVisible()
            await observerPage.evaluate(() => {
                /** @type {unknown[]} Gespeicherte Broadcast-Nutzlasten dieser Seite. */
                window.__pfarrplanerE2eChanges = []
                window.addEventListener('pfarrplaner:service-changed', (event) => {
                    window.__pfarrplanerE2eChanges.push(event.detail)
                })
            })
            await waitForRealtimeConnection(observerPage)

            const expectedPrefix =
                new URL(config.baseURL).protocol === 'https:' ? 'wss://' : 'ws://'
            await expect
                .poll(() => websocketUrls.find((url) => url.startsWith(expectedPrefix)), {
                    timeout: 20_000,
                    message: `Der Browser hat keine WebSocket-Verbindung mit ${expectedPrefix} aufgebaut.`,
                })
                .toBeDefined()

            await actorPage.goto(absoluteUrl(config, '/'))
            const token = await csrfToken(actor, config)
            const newDescription = `E2E Echtzeit ${Date.now().toString(36)}`
            const response = await actor.request.patch(
                absoluteUrl(config, `/api/service/${config.serviceId}`),
                {
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        // Sanctum erkennt Session-Auth nur für Frontend-Requests. Der
                        // APIRequestContext sendet anders als der Browser standardmäßig
                        // weder Origin noch Referer und würde sonst mit 401 abgewiesen.
                        Origin: config.baseURL,
                        Referer: absoluteUrl(config, '/'),
                        'X-CSRF-TOKEN': token,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    // Nicht den Titel ändern: der Gottesdienst-Slug würde sich ändern
                    // und die Fixtures der nachfolgenden Sitzplatz-Tests wären ungültig.
                    data: { description: newDescription },
                },
            )
            expect(response.ok()).toBe(true)

            await expect
                .poll(
                    async () =>
                        observerPage.evaluate(
                            () => /** @type {unknown[]} */ (window.__pfarrplanerE2eChanges).length,
                        ),
                    {
                        timeout: 20_000,
                        message: 'Die beobachtende Sitzung hat keinen Broadcast erhalten.',
                    },
                )
                .toBeGreaterThan(0)

            const payload = await observerPage.evaluate(
                () => /** @type {Record<string, unknown>} */ (window.__pfarrplanerE2eChanges[0]),
            )
            expect(payload).toMatchObject({
                change: 'updated',
                serviceId: Number(config.serviceId),
            })
        } finally {
            await observer.close()
            await actor.close()
        }
    })
})
