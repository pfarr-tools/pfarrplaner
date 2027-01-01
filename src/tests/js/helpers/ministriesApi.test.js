import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { fetchMinistries } from '@/helpers/ministriesApi'

describe('ministries API client', () => {
    beforeEach(() => {
        globalThis.route = vi.fn(() => '/api/ministries/list')
    })

    afterEach(() => {
        delete globalThis.route
    })

    it('liefert die Dienstkategorien', async () => {
        const get = vi.fn().mockResolvedValue({ data: [{ category: 'Lektor:in' }] })
        const api = vi.fn(() => ({ get }))

        await expect(fetchMinistries(api)).resolves.toEqual([{ category: 'Lektor:in' }])
        expect(get).toHaveBeenCalledWith('/api/ministries/list')
    })

    it('weist ungültige Listen zurück', async () => {
        const api = vi.fn(() => ({ get: vi.fn().mockResolvedValue({ data: {} }) }))

        await expect(fetchMinistries(api)).rejects.toThrow('Dienste-Liste')
    })
})
