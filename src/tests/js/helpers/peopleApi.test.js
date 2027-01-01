import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
    activatePerson,
    findPersonByEmail,
    fetchPeopleSelect,
    searchPeople,
} from '@/helpers/peopleApi'

describe('people API client', () => {
    beforeEach(() => {
        globalThis.route = vi.fn((name, params) => {
            if (name === 'api.people.search') return `/api/people/search/${params.searchString}`
            if (name === 'api.people.activate')
                return `/api/people/activate/${params.user}/${params.city}`
            return `/api/${name}`
        })
    })

    afterEach(() => {
        delete globalThis.route
    })

    it('lädt Personen und Teams mit optionaler Anfragekonfiguration', async () => {
        const get = vi.fn().mockResolvedValue({
            data: { users: [{ id: 1, name: 'Anna' }], teams: [] },
        })
        const api = vi.fn(() => ({ get }))

        await expect(fetchPeopleSelect(api, { timeout: 5000 })).resolves.toEqual({
            users: [{ id: 1, name: 'Anna' }],
            teams: [],
        })
        expect(globalThis.route).toHaveBeenCalledWith('api.people.select')
        expect(get).toHaveBeenCalledWith('/api/api.people.select', { timeout: 5000 })
    })

    it('weist ungültige Auswahlantworten zurück', async () => {
        const api = vi.fn(() => ({ get: vi.fn().mockResolvedValue({ data: { users: null } }) }))

        await expect(fetchPeopleSelect(api)).rejects.toThrow('Personenauswahl')
    })

    it('sucht Personen und prüft E-Mail-Adressen', async () => {
        const post = vi
            .fn()
            .mockResolvedValueOnce({ data: [{ id: 2, name: 'Berta' }] })
            .mockResolvedValueOnce({ data: { person: { id: 3, name: 'Carla' } } })
        const api = vi.fn(() => ({ post }))

        await expect(searchPeople(api, 'Berta')).resolves.toEqual([{ id: 2, name: 'Berta' }])
        expect(post).toHaveBeenNthCalledWith(1, '/api/people/search/Berta')

        await expect(findPersonByEmail(api, 'carla@example.test')).resolves.toEqual({
            person: { id: 3, name: 'Carla' },
        })
        expect(post).toHaveBeenNthCalledWith(2, '/api/api.people.email', {
            email: 'carla@example.test',
        })
    })

    it('aktiviert eine Person in einem Gemeindekontext', async () => {
        const post = vi.fn().mockResolvedValue({ data: true })
        const api = vi.fn(() => ({ post }))

        await expect(activatePerson(api, 4, 5)).resolves.toBe(true)
        expect(post).toHaveBeenCalledWith('/api/people/activate/4/5')
    })
})
