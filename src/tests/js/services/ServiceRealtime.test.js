import { afterEach, describe, expect, it } from 'vitest'
import { createServiceRealtime } from '@/services/ServiceRealtime.js'

describe('service realtime connection', () => {
    afterEach(() => {
        // Setup-BeforeEach erwartet ein vorhandenes Laravel-Objekt; nur den
        // Realtime-Testwert entfernen, nicht das globale Setup.
        window.Laravel = { permissions: [] }
    })

    it('passes a cluster to Pusher even for the local Soketi connection', () => {
        window.Laravel = {
            realtime: {
                key: 'local-key',
                host: '127.0.0.1',
                port: 6601,
                scheme: 'http',
            },
        }

        const echo = createServiceRealtime()

        expect(echo.connector.options.cluster).toBe('mt1')
        echo.disconnect()
    })

    it('verwendet ws auf einer HTTP-Seite', () => {
        window.Laravel = {
            realtime: {
                key: 'local-key',
                host: '127.0.0.1',
                port: 6601,
                scheme: 'http',
            },
        }

        const echo = createServiceRealtime()

        expect(echo.connector.options.forceTLS).toBe(false)
        expect(echo.connector.options.enabledTransports).toEqual(['ws'])
        echo.disconnect()
    })

    it('verwendet wss, wenn das konfigurierte Schema https ist', () => {
        window.Laravel = {
            realtime: {
                key: 'remote-key',
                host: 'example.test',
                port: 443,
                scheme: 'https',
            },
        }

        const echo = createServiceRealtime()

        expect(echo.connector.options.forceTLS).toBe(true)
        expect(echo.connector.options.enabledTransports).toEqual(['wss'])
        echo.disconnect()
    })
})
