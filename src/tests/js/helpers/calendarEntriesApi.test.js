import { buildCalendarEntryParams, fetchCalendarEntries } from '@/helpers/calendarEntriesApi'

describe('calendar entries API client', () => {
    it('serialisiert Filter kompakt als Query-Parameter', () => {
        expect(
            buildCalendarEntryParams({
                from: '2026-06-01T00:00:00Z',
                to: '2026-07-01T00:00:00Z',
                types: ['service', 'absence'],
                cityIds: [3, 4],
                busy: true,
            }),
        ).toEqual({
            from: '2026-06-01T00:00:00Z',
            to: '2026-07-01T00:00:00Z',
            types: 'service,absence',
            city_ids: '3,4',
            busy: true,
        })
    })

    it('lädt Einträge über die benannte Route und liefert die Datenliste', async () => {
        const get = vi.fn().mockResolvedValue({ data: { data: [{ id: 1, uuid: 'abc' }] } })
        const api = vi.fn(() => ({ get }))
        globalThis.route = vi.fn(() => '/api/kalender/eintraege')

        const result = await fetchCalendarEntries(api, {
            from: '2026-06-01T00:00:00Z',
            to: '2026-07-01T00:00:00Z',
        })

        expect(globalThis.route).toHaveBeenCalledWith('calendar.entries')
        expect(get).toHaveBeenCalledWith('/api/kalender/eintraege', {
            params: {
                from: '2026-06-01T00:00:00Z',
                to: '2026-07-01T00:00:00Z',
            },
        })
        expect(result).toEqual([{ id: 1, uuid: 'abc' }])
        delete globalThis.route
    })
})
