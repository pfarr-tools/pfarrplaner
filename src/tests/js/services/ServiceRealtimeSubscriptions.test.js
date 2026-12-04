import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const instances = vi.hoisted(() => [])

vi.mock('laravel-echo', () => ({
    default: class EchoStub {
        /** Erzeugt einen Echo-Stub und registriert ihn für die Tests. */
        constructor() {
            this.channels = []
            this.left = []
            this.listeners = {}
            instances.push(this)
        }

        /**
         * Meldet einen privaten Kanal als abonniert.
         *
         * @param {string} name Name des Kanals.
         * @returns {object} Stub des Kanals.
         */
        private(name) {
            this.channels.push(name)
            const listeners = this.listeners
            const channel = {
                listen(event, callback) {
                    listeners[event] = callback
                    return channel
                },
            }
            return channel
        }

        /**
         * Verlässt einen zuvor abonnierten Kanal.
         *
         * @param {string} name Name des Kanals.
         * @returns {void}
         */
        leave(name) {
            this.left.push(name)
        }
    },
}))

import {
    initializeServiceRealtime,
    SERVICE_REALTIME_CHANGED_EVENT,
} from '@/services/ServiceRealtime.js'

describe('initializeServiceRealtime', () => {
    beforeEach(() => {
        instances.length = 0
        window.Laravel = {
            permissions: [],
            realtime: {
                key: 'local-key',
                host: '127.0.0.1',
                port: 6601,
                scheme: 'http',
            },
        }
    })

    afterEach(() => {
        delete window.Laravel.realtime
    })

    it('abonniert die Kanäle aller sichtbaren Gemeinden', () => {
        const cleanup = initializeServiceRealtime({
            currentUser: { data: { cities: [1, 2] } },
        })

        expect(instances).toHaveLength(1)
        expect(instances[0].channels).toEqual(['services.city.1', 'services.city.2'])
        expect(cleanup).toBeTypeOf('function')
    })

    it('verlässt alle abonnierten Kanäle beim Aufräumen', () => {
        const cleanup = initializeServiceRealtime({
            currentUser: { data: { cities: [3] } },
        })

        cleanup()

        expect(instances[0].left).toEqual(['services.city.3'])
    })

    it('meldet Änderungen als Browser-Event mit dem Payload', () => {
        initializeServiceRealtime({ currentUser: { data: { cities: [4] } } })
        const empfänger = vi.fn()
        window.addEventListener(SERVICE_REALTIME_CHANGED_EVENT, empfänger)

        instances[0].listeners['.service.changed']({ id: 42 })

        expect(empfänger).toHaveBeenCalledOnce()
        expect(empfänger.mock.calls[0][0].detail).toEqual({ id: 42 })
        window.removeEventListener(SERVICE_REALTIME_CHANGED_EVENT, empfänger)
    })

    it('abonniert nichts ohne Realtime-Konfiguration', () => {
        delete window.Laravel.realtime

        const cleanup = initializeServiceRealtime({
            currentUser: { data: { cities: [1] } },
        })

        expect(instances).toHaveLength(0)
        expect(cleanup()).toBeUndefined()
    })
})
