import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
    fetchFuneralAfterDuty,
    fetchFuneralAvailabilityMembers,
    fetchFuneralAvailabilityPools,
    fetchFuneralPastorContext,
} from '@/helpers/funeralAvailabilityApi'

describe('funeral availability API client', () => {
    beforeEach(() => {
        globalThis.route = vi.fn(
            (name, params) =>
                `${name}:${params?.poolmaster ?? params?.city ?? ''}:${params?.date ?? params?.pastor ?? ''}`,
        )
    })

    afterEach(() => {
        delete globalThis.route
    })

    it('liefert Pools und Mitgliederverfügbarkeit', async () => {
        const get = vi
            .fn()
            .mockResolvedValueOnce({ data: { pools: [{ id: 1 }] } })
            .mockResolvedValueOnce({ data: { date: '2026-06-10', users: [{ id: 2 }] } })
        const api = vi.fn(() => ({ get }))

        await expect(fetchFuneralAvailabilityPools(api, 5)).resolves.toEqual([{ id: 1 }])
        await expect(fetchFuneralAvailabilityMembers(api, 1, 5, '2026-06-10', 8)).resolves.toEqual([
            { id: 2 },
        ])
        expect(get).toHaveBeenNthCalledWith(1, 'api.funeral-availability.pools:5:')
        expect(get).toHaveBeenNthCalledWith(2, 'api.funeral-availability.members:1:2026-06-10', {
            params: { exclude_service_id: 8 },
        })
    })

    it('liefert Kontext und Nachdienst-Kalender', async () => {
        const get = vi
            .fn()
            .mockResolvedValueOnce({
                data: { absent: true, absence_end: null, pastor: { id: 2, name: 'A' } },
            })
            .mockResolvedValueOnce({ data: { days: [], direct_contact_required: true } })
        const api = vi.fn(() => ({ get }))

        await expect(fetchFuneralPastorContext(api, 1, 5, 2)).resolves.toEqual({
            absent: true,
            absence_end: null,
            pastor: { id: 2, name: 'A' },
        })
        await expect(fetchFuneralAfterDuty(api, 1, 5, 2)).resolves.toEqual({
            days: [],
            direct_contact_required: true,
        })
    })
})
