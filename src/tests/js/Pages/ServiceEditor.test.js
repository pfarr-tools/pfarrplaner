import { beforeEach, describe, expect, it, vi } from 'vitest'
import ServiceEditor from '@/Pages/serviceEditor.vue'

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
 * Erzeugt einen Minimal-Gottesdienst für den Editor.
 *
 * @param {Record<string, unknown>} overrides Abweichende Felder.
 * @returns {Record<string, unknown>} Gottesdienst-Datensatz.
 */
function makeService(overrides = {}) {
    return {
        id: 1,
        slug: 'gd-1',
        event_class: 'service',
        city: { id: 1, name: 'Musterstadt', default_ministries: [] },
        pastors: [],
        organists: [],
        sacristans: [],
        tags: [],
        service_groups: [],
        related_cities: [],
        ministriesByCategory: {},
        attachments: [],
        ...overrides,
    }
}

/**
 * Erzeugt eine Editor-Instanz mit gemocktem API-Client.
 *
 * @param {object} api Gemockter API-Client.
 * @param {Record<string, unknown>} service Gottesdienst-Datensatz.
 * @returns {Record<string, any>} Testkontext mit Daten und Methoden.
 */
function createContext(api, service = makeService()) {
    const data = ServiceEditor.data.call({
        service,
        tab: '',
        $page: { props: { currentUser: { data: { api_token: '' } } } },
    })
    return {
        ...data,
        ...ServiceEditor.methods,
        /** Liefert den gemockten API-Client. */
        $api: () => api,
        $forceUpdate: vi.fn(),
        $inertia: { patch: vi.fn() },
    }
}

beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(window.route).mockImplementation((name) => {
        if (name === 'api.people.select') return '/api/people.select'
        if (name === 'api.ministries.list') return '/api/ministries.list'
        return `/${name}`
    })
})

describe('ServiceEditor people loading', () => {
    it('loads people, teams and ministries with bounded requests and keeps selected participants for saving', async () => {
        const api = {
            get: vi.fn((url) => {
                if (url === '/api/people.select') {
                    return Promise.resolve({
                        data: {
                            users: [{ id: 7, name: 'Anna Muster' }],
                            teams: [{ id: 3, name: 'Team Muster' }],
                        },
                    })
                }
                if (url === '/api/ministries.list') {
                    return Promise.resolve({ data: [{ category: 'Lektor:in' }] })
                }
                return Promise.reject(new Error('unexpected URL: ' + url))
            }),
        }
        const context = createContext(
            api,
            makeService({ pastors: [{ id: 9, name: 'Bestehende Person' }] }),
        )

        ServiceEditor.mounted.call(context)
        await flushPromises()

        expect(context.peopleLoaded).toBe(true)
        expect(context.ministriesLoaded).toBe(true)
        expect(context.peopleError).toBe('')
        expect(context.lists.users).toEqual([{ id: 7, name: 'Anna Muster' }])
        expect(context.lists.teams).toEqual([{ id: 3, name: 'Team Muster' }])
        expect(context.lists.ministries).toEqual([{ category: 'Lektor:in' }])
        expect(api.get).toHaveBeenCalledWith(
            '/api/people.select',
            expect.objectContaining({ timeout: expect.any(Number) }),
        )
        expect(api.get).toHaveBeenCalledWith(
            '/api/ministries.list',
            expect.objectContaining({ timeout: expect.any(Number) }),
        )

        context.editedService.pastors = [
            { id: 9, name: 'Bestehende Person' },
            { id: 7, name: 'Anna Muster' },
        ]
        context.saveService(false)

        expect(context.$inertia.patch).toHaveBeenCalledOnce()
        const payload = context.$inertia.patch.mock.calls[0][1]
        expect(payload.participants.P).toEqual([9, 7])
    })

    it('shows an error after a partial failure and retries to load both lists', async () => {
        let peopleAvailable = false
        const api = {
            get: vi.fn((url) => {
                if (url === '/api/people.select') {
                    if (!peopleAvailable) return Promise.reject(new Error('people failed'))
                    return Promise.resolve({
                        data: {
                            users: [{ id: 7, name: 'Anna Muster' }],
                            teams: [{ id: 3, name: 'Team Muster' }],
                        },
                    })
                }
                if (url === '/api/ministries.list') {
                    return Promise.resolve({ data: [{ category: 'Lektor:in' }] })
                }
                return Promise.reject(new Error('unexpected URL: ' + url))
            }),
        }
        const context = createContext(api)

        await context.loadPeopleLists()

        expect(context.peopleLoaded).toBe(false)
        expect(context.ministriesLoaded).toBe(true)
        expect(context.peopleError).toContain('nicht vollständig geladen')
        expect(context.peopleError).toContain('Strg+F5')
        expect(context.lists.ministries).toEqual([{ category: 'Lektor:in' }])

        peopleAvailable = true
        await context.loadPeopleLists()

        expect(context.peopleLoaded).toBe(true)
        expect(context.ministriesLoaded).toBe(true)
        expect(context.peopleError).toBe('')
        expect(context.lists.users).toEqual([{ id: 7, name: 'Anna Muster' }])
    })

    it('does not show an error while a delayed request is still pending', async () => {
        const peopleRequest = createDeferred()
        const api = {
            get: vi.fn((url) => {
                if (url === '/api/people.select') return peopleRequest.promise
                if (url === '/api/ministries.list') {
                    return Promise.resolve({ data: [{ category: 'Lektor:in' }] })
                }
                return Promise.reject(new Error('unexpected URL: ' + url))
            }),
        }
        const context = createContext(api)

        const loading = context.loadPeopleLists()
        await flushPromises()

        expect(context.ministriesLoaded).toBe(true)
        expect(context.peopleLoaded).toBe(false)
        expect(context.peopleError).toBe('')

        peopleRequest.resolve({
            data: { users: [{ id: 7, name: 'Anna Muster' }], teams: [] },
        })
        await loading

        expect(context.peopleLoaded).toBe(true)
        expect(context.peopleError).toBe('')
        expect(context.lists.users).toEqual([{ id: 7, name: 'Anna Muster' }])
    })

    it('ignores late responses from an older request and malformed responses', async () => {
        const firstPeopleRequest = createDeferred()
        const secondPeopleRequest = createDeferred()
        let peopleCall = 0
        const api = {
            get: vi.fn((url) => {
                if (url === '/api/people.select') {
                    peopleCall++
                    if (peopleCall === 1) return firstPeopleRequest.promise
                    if (peopleCall === 2) return secondPeopleRequest.promise
                    return Promise.resolve({ data: { users: null, teams: [] } })
                }
                if (url === '/api/ministries.list') {
                    return Promise.resolve({ data: [{ category: 'Lektor:in' }] })
                }
                return Promise.reject(new Error('unexpected URL: ' + url))
            }),
        }
        const context = createContext(api)

        const first = context.loadPeopleLists()
        const second = context.loadPeopleLists()
        secondPeopleRequest.resolve({
            data: { users: [{ id: 2, name: 'Neue Person' }], teams: [] },
        })
        await second
        expect(context.lists.users).toEqual([{ id: 2, name: 'Neue Person' }])

        firstPeopleRequest.resolve({
            data: { users: [{ id: 1, name: 'Alte Person' }], teams: [] },
        })
        await first
        expect(context.lists.users).toEqual([{ id: 2, name: 'Neue Person' }])

        await context.loadPeopleLists()
        expect(context.peopleError).toContain('nicht vollständig geladen')
        expect(context.lists.users).toEqual([{ id: 2, name: 'Neue Person' }])
    })
})
