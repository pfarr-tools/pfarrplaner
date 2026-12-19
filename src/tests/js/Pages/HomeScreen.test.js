import { afterAll, beforeEach, describe, expect, it, vi } from 'vitest'
import HomeScreen from '@/Pages/HomeScreen.vue'

/**
 * Erzeugt ein kontrollierbares Promise für verzögerte API-Antworten.
 *
 * @returns {{promise: Promise<unknown>, resolve: Function, reject: Function}} Deferred-Objekt.
 */
function createDeferred() {
    let resolve
    let reject
    const promise = new Promise((res, rej) => {
        resolve = res
        reject = rej
    })
    return { promise, resolve, reject }
}

/**
 * Wartet auf ausstehende Promise-Ketten.
 *
 * @returns {Promise<void>} Abschluss des aktuellen Microtask-Durchlaufs.
 */
async function flushPromises() {
    await new Promise((resolve) => setTimeout(resolve, 0))
}

/**
 * Erzeugt eine Startseiten-Instanz mit gemocktem API-Client.
 *
 * @param {object} api Gemockter API-Client.
 * @param {Array<Record<string, unknown>>} tabs Tab-Konfiguration.
 * @returns {Record<string, any>} Testkontext mit Daten und Methoden.
 */
function createContext(api, tabs = [{ type: 'nextServices', config: {} }]) {
    const propsContext = {
        user: { first_name: 'Test', last_name: 'Person' },
        settings: {
            homeScreenConfig: { wizardButtons: 0, showReplacements: false },
            homeScreenTabsConfig: { tabs },
        },
        activeTab: '',
        tabTitles: {},
        cities: [],
        masteredPools: [],
        replacements: [],
    }
    const data = HomeScreen.data.call(propsContext)
    const context = {
        ...data,
        ...HomeScreen.methods,
        mounted: HomeScreen.mounted,
        beforeUnmount: HomeScreen.beforeUnmount,
        tabTitles: {},
        /** Liefert den gemockten API-Client. */
        $api: () => api,
        $forceUpdate: vi.fn(),
    }
    HomeScreen.created.call(context)
    return context
}

const originalRoute = window.route

beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(window.route).mockImplementation((name, parameters = {}) => {
        if (name === 'api.tab') return `/api/tab/${parameters.tab}`
        if (name === 'api.tab.count') return `/api/tab/${parameters.tab}/count`
        if (name === 'api.calendar.quick-pick') return `/api/quick-pick/${parameters.date}`
        return `/${name}`
    })
})

afterAll(() => {
    window.route = originalRoute
})

describe('HomeScreen', () => {
    it('keeps numerically enabled wizard buttons from the saved settings', () => {
        const data = HomeScreen.data.call({
            settings: {
                homeScreenConfig: { wizardButtons: 1 },
                homeScreenTabsConfig: { tabs: [] },
            },
            activeTab: '',
            tabTitles: {},
        })

        expect(data.config.wizardButtons).toBe(1)
    })

    it('loads all tabs, counts and quick-pick independently with bounded requests', async () => {
        const api = {
            get: vi.fn((url) => {
                if (url === '/api/tab/nextServices0') {
                    return Promise.resolve({
                        data: { data: { key: 'nextServices0', filled: true, services: [] } },
                    })
                }
                if (url === '/api/tab/absences1') {
                    return Promise.resolve({
                        data: { data: { key: 'absences1', filled: true, absences: [] } },
                    })
                }
                if (url.endsWith('/count')) {
                    return Promise.resolve({ data: { key: url.split('/')[3], count: 2 } })
                }
                if (url.startsWith('/api/quick-pick/')) {
                    return Promise.resolve({ data: [{ id: 5, slug: 'gd' }] })
                }
                return Promise.reject(new Error('unexpected URL: ' + url))
            }),
        }
        const context = createContext(api, [
            { type: 'nextServices', config: {} },
            { type: 'absences', config: {} },
        ])

        context.mounted()
        await flushPromises()
        context.beforeUnmount()

        expect(context.myTabs['nextServices0'].loaded).toBe(true)
        expect(context.myTabs['nextServices0'].filled).toBe(true)
        expect(context.myTabs['absences1'].loaded).toBe(true)
        expect(context.myTabs['nextServices0'].count).toBe(2)
        expect(context.myQuickPickerLoading).toBe(false)
        expect(context.myQuickPickerServices).toEqual([{ id: 5, slug: 'gd' }])
        expect(context.myQuickPickerError).toBe('')
        expect(api.get).toHaveBeenCalledWith(
            '/api/tab/nextServices0',
            expect.objectContaining({ timeout: expect.any(Number) }),
        )
        expect(api.get).toHaveBeenCalledWith(
            expect.stringMatching(/^\/api\/quick-pick\//),
            expect.objectContaining({ timeout: expect.any(Number) }),
        )
    })

    it('shows an error for a failed tab without blocking other tabs or quick pick and retries', async () => {
        let failFirstTab = true
        const api = {
            get: vi.fn((url) => {
                if (url === '/api/tab/nextServices0') {
                    if (failFirstTab) return Promise.reject(new Error('server error'))
                    return Promise.resolve({
                        data: { data: { key: 'nextServices0', filled: true, services: [] } },
                    })
                }
                if (url === '/api/tab/absences1') {
                    return Promise.resolve({
                        data: { data: { key: 'absences1', filled: true, absences: [] } },
                    })
                }
                if (url.endsWith('/count')) {
                    if (url.startsWith('/api/tab/nextServices0/') && failFirstTab) {
                        return Promise.reject(new Error('count failed'))
                    }
                    return Promise.resolve({ data: { key: url.split('/')[3], count: 3 } })
                }
                if (url.startsWith('/api/quick-pick/')) {
                    return Promise.resolve({ data: [] })
                }
                return Promise.reject(new Error('unexpected URL: ' + url))
            }),
        }
        const context = createContext(api, [
            { type: 'nextServices', config: {} },
            { type: 'absences', config: {} },
        ])

        context.mounted()
        await flushPromises()
        context.beforeUnmount()

        expect(context.myTabs['nextServices0'].loaded).toBe(false)
        expect(context.myTabs['nextServices0'].error).toContain('nicht geladen')
        expect(context.myTabs['nextServices0'].error).toContain('Strg+F5')
        expect(context.myTabs['absences1'].loaded).toBe(true)
        expect(context.myQuickPickerLoading).toBe(false)

        failFirstTab = false
        context.retryTab('nextServices0')
        await flushPromises()

        expect(context.myTabs['nextServices0'].loaded).toBe(true)
        expect(context.myTabs['nextServices0'].error).toBe('')
        expect(context.myTabs['nextServices0'].count).toBe(3)
        expect(context.myTabs['absences1'].loaded).toBe(true)
    })

    it('continues loading other tabs and quick pick while the active tab is delayed', async () => {
        const activeTab = createDeferred()
        const api = {
            get: vi.fn((url) => {
                if (url === '/api/tab/nextServices0') return activeTab.promise
                if (url === '/api/tab/absences1') {
                    return Promise.resolve({
                        data: { data: { key: 'absences1', filled: true, absences: [] } },
                    })
                }
                if (url.endsWith('/count')) {
                    return Promise.resolve({ data: { key: url.split('/')[3], count: 1 } })
                }
                if (url.startsWith('/api/quick-pick/')) {
                    return Promise.resolve({ data: [{ id: 9, slug: 'spaet' }] })
                }
                return Promise.reject(new Error('unexpected URL: ' + url))
            }),
        }
        const context = createContext(api, [
            { type: 'nextServices', config: {} },
            { type: 'absences', config: {} },
        ])

        context.mounted()
        await flushPromises()
        context.beforeUnmount()

        expect(context.myTabs['nextServices0'].loaded).toBe(false)
        expect(context.myTabs['absences1'].loaded).toBe(true)
        expect(context.myQuickPickerServices).toEqual([{ id: 9, slug: 'spaet' }])
        expect(context.myQuickPickerLoading).toBe(false)

        activeTab.resolve({
            data: { data: { key: 'nextServices0', filled: true, services: [] } },
        })
        await flushPromises()
        expect(context.myTabs['nextServices0'].loaded).toBe(true)
    })

    it('keeps quick-pick data on malformed responses and ignores late responses', async () => {
        const firstRequest = createDeferred()
        const secondRequest = createDeferred()
        let call = 0
        const api = {
            get: vi.fn((url) => {
                if (!url.startsWith('/api/quick-pick/')) return Promise.resolve({ data: {} })
                call++
                if (call === 1) return firstRequest.promise
                if (call === 2) return secondRequest.promise
                return Promise.resolve({ data: null })
            }),
        }
        const context = createContext(api)

        const first = context.quickPickDate('01.01.2026')
        const second = context.quickPickDate('02.01.2026')
        secondRequest.resolve({ data: [{ id: 2, slug: 'neu' }] })
        await second
        expect(context.myQuickPickerServices).toEqual([{ id: 2, slug: 'neu' }])

        firstRequest.resolve({ data: [{ id: 1, slug: 'alt' }] })
        await first
        expect(context.myQuickPickerServices).toEqual([{ id: 2, slug: 'neu' }])

        await context.quickPickDate('03.01.2026')
        expect(context.myQuickPickerError).toContain('nicht geladen')
        expect(context.myQuickPickerError).toContain('Strg+F5')
        expect(context.myQuickPickerLoading).toBe(false)
        expect(context.myQuickPickerServices).toEqual([{ id: 2, slug: 'neu' }])
    })

    it('keeps existing tab data when a refresh fails or returns malformed data', async () => {
        const api = {
            get: vi.fn(() =>
                Promise.resolve({
                    data: { data: { key: 'nextServices0', filled: true, services: [{ id: 1 }] } },
                }),
            ),
        }
        const context = createContext(api)
        await context.loadTabData('nextServices0')
        expect(context.myTabs['nextServices0'].loaded).toBe(true)
        expect(context.myTabs['nextServices0'].services).toEqual([{ id: 1 }])

        api.get.mockRejectedValueOnce(new Error('network error'))
        await context.refreshTabData('nextServices0')
        expect(context.myTabs['nextServices0'].services).toEqual([{ id: 1 }])

        api.get.mockResolvedValueOnce({ data: { data: null } })
        await context.refreshTabData('nextServices0')
        expect(context.myTabs['nextServices0'].services).toEqual([{ id: 1 }])
    })

    it('offers quick-pick retry after an error and clears it on success', async () => {
        let fail = true
        const api = {
            get: vi.fn((url) => {
                if (!url.startsWith('/api/quick-pick/')) return Promise.resolve({ data: {} })
                if (fail) return Promise.reject(new Error('network error'))
                return Promise.resolve({ data: [{ id: 3, slug: 'da' }] })
            }),
        }
        const context = createContext(api)

        await context.quickPickDate('01.01.2026')
        expect(context.myQuickPickerLoading).toBe(false)
        expect(context.myQuickPickerError).toContain('nicht geladen')
        expect(context.myQuickPickerError).toContain('Strg+F5')

        fail = false
        await context.retryQuickPick()
        expect(context.myQuickPickerError).toBe('')
        expect(context.myQuickPickerLoading).toBe(false)
        expect(context.myQuickPickerServices).toEqual([{ id: 3, slug: 'da' }])
    })
})
