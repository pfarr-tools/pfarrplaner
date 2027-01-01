import { describe, expect, it, vi } from 'vitest'
import { isRecord, resolveApiClientSource } from '@/helpers/apiTransport'

describe('API transport helpers', () => {
    it('löst einen API-Getter und eine Axios-Instanz gleich auf', () => {
        const client = { get: vi.fn() }
        const getter = vi.fn(() => client)

        expect(resolveApiClientSource(getter)).toBe(client)
        expect(resolveApiClientSource(client)).toBe(client)
        expect(getter).toHaveBeenCalledOnce()
    })

    it('erkennt nur echte Objekte als Records', () => {
        expect(isRecord({})).toBe(true)
        expect(isRecord([])).toBe(false)
        expect(isRecord(null)).toBe(false)
        expect(isRecord('text')).toBe(false)
    })
})
