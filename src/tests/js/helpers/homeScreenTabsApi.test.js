import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { fetchHomeScreenTab, fetchHomeScreenTabCount } from '@/helpers/homeScreenTabsApi'

describe('home screen tabs API client', () => {
    beforeEach(() => {
        globalThis.route = vi.fn(
            (name, params) => `/api/tab/${params.tab}${name.endsWith('count') ? '/count' : ''}`,
        )
    })

    afterEach(() => {
        delete globalThis.route
    })

    it('liefert Reiterdaten und Zählerstände', async () => {
        const get = vi
            .fn()
            .mockResolvedValueOnce({ data: { data: { key: 'absences1', filled: true } } })
            .mockResolvedValueOnce({ data: { key: 'absences1', count: 3 } })
        const api = vi.fn(() => ({ get }))

        await expect(fetchHomeScreenTab(api, 'absences1', { timeout: 100 })).resolves.toEqual({
            key: 'absences1',
            filled: true,
        })
        expect(get).toHaveBeenNthCalledWith(1, '/api/tab/absences1', { timeout: 100 })

        await expect(fetchHomeScreenTabCount(api, 'absences1')).resolves.toEqual({
            key: 'absences1',
            count: 3,
        })
        expect(get).toHaveBeenNthCalledWith(2, '/api/tab/absences1/count')
    })

    it('liefert null für fehlende oder ungültige Daten', async () => {
        const get = vi
            .fn()
            .mockResolvedValueOnce({ data: { data: null } })
            .mockResolvedValueOnce({ data: { key: 'other', count: '3' } })
        const api = vi.fn(() => ({ get }))

        await expect(fetchHomeScreenTab(api, 'absences1')).resolves.toBeNull()
        await expect(fetchHomeScreenTabCount(api, 'absences1')).resolves.toBeNull()
    })
})
