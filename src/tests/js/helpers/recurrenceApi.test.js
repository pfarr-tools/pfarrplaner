import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
    createRecurrenceException,
    deleteRecurrenceException,
    fetchRecurrenceExceptions,
    previewRecurrence,
} from '@/helpers/recurrenceApi'

describe('recurrence API client', () => {
    beforeEach(() => {
        globalThis.route = vi.fn((name, params) => `${name}:${params?.service ?? ''}`)
    })

    afterEach(() => {
        delete globalThis.route
    })

    it('lädt Ausnahmen über die typisierte Route', async () => {
        const get = vi.fn().mockResolvedValue({ data: { data: [{ id: 1, kind: 'cancel' }] } })
        const api = vi.fn(() => ({ get }))

        const result = await fetchRecurrenceExceptions(api, 12)

        expect(globalThis.route).toHaveBeenCalledWith('api.service.recurrence-exceptions.index', {
            service: 12,
        })
        expect(get).toHaveBeenCalledWith('api.service.recurrence-exceptions.index:12')
        expect(result).toEqual([{ id: 1, kind: 'cancel' }])
    })

    it('legt Ausnahmen an, löscht sie und fragt die Vorschau ab', async () => {
        const post = vi
            .fn()
            .mockResolvedValueOnce({ data: { data: { id: 9, kind: 'add' } } })
            .mockResolvedValueOnce({
                data: {
                    service_id: 12,
                    coverage_complete: false,
                    warnings: ['Warnung'],
                    occurrences: [],
                },
            })
        const del = vi.fn().mockResolvedValue({ data: [] })
        const api = vi.fn(() => ({ post, delete: del }))

        await expect(
            createRecurrenceException(api, 12, { kind: 'add', starts_at: '2027-06-06T10:00:00Z' }),
        ).resolves.toEqual({ id: 9, kind: 'add' })
        expect(post).toHaveBeenCalledWith('api.service.recurrence-exceptions.store:12', {
            kind: 'add',
            starts_at: '2027-06-06T10:00:00Z',
        })

        await deleteRecurrenceException(api, 12, 9)
        expect(globalThis.route).toHaveBeenCalledWith('api.service.recurrence-exceptions.destroy', {
            service: 12,
            exception: 9,
        })
        expect(del).toHaveBeenCalledWith('api.service.recurrence-exceptions.destroy:12')

        await expect(previewRecurrence(api, 12, { rrule: 'FREQ=WEEKLY' })).resolves.toEqual({
            service_id: 12,
            coverage_complete: false,
            warnings: ['Warnung'],
            occurrences: [],
        })
        expect(post).toHaveBeenLastCalledWith('api.service.recurrence.preview:12', {
            rrule: 'FREQ=WEEKLY',
        })
    })
})
