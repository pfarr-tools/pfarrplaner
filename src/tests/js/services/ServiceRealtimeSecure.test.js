// @vitest-environment-options { "url": "https://pfarrplaner.test/" }
import { afterEach, describe, expect, it } from 'vitest'
import { createServiceRealtime } from '@/services/ServiceRealtime.js'

describe('service realtime connection auf HTTPS-Seiten', () => {
    afterEach(() => {
        delete window.Laravel
    })

    /**
     * Erzeugt eine Realtime-Konfiguration mit absichtlich unsicherem Schema.
     *
     * @param {number} port Port der Browserverbindung.
     * @returns {void} Nichts; die Konfiguration steht in `window.Laravel`.
     */
    function configureInsecureScheme(port) {
        window.Laravel = {
            realtime: {
                key: 'remote-key',
                host: 'pfarrplaner.test',
                port,
                scheme: 'http',
            },
        }
    }

    it('erzwingt wss, obwohl die Konfiguration http meldet', () => {
        configureInsecureScheme(443)

        const echo = createServiceRealtime()

        expect(window.location.protocol).toBe('https:')
        expect(echo.connector.options.forceTLS).toBe(true)
        expect(echo.connector.options.enabledTransports).toEqual(['wss'])
        echo.disconnect()
    })
})
