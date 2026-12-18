import { mount } from '@vue/test-utils'
import { vi } from 'vitest'
import CalendarPage from '@/Pages/Calendar/Calendar.vue'

const calendarApi = {
    get: vi.fn(() => Promise.resolve({ data: {} })),
}

/**
 * Mountet die Kalenderseite mit übergebenen Properties.
 */
function mountCalendarPage(props = {}, settings = {}) {
    return mount(CalendarPage, {
        props: {
            date: '2024-01',
            cities: [{ id: 1, name: 'Musterstadt', childIds: [], is_org: false }],
            years: [2024],
            canCreate: true,
            ministries: [],
            writableCities: [],
            calendars: [{ id: 'events-1', name: 'Kalender 1' }],
            initialCalendarData: { loadedDate: '2024-01', data: {} },
            ...props,
        },
        global: {
            stubs: {
                Modal: { template: '<div><slot /></div>' },
                PeopleSelect: true,
                FormSelectize: true,
                FormCheck: true,
                CalendarNavTop: true,
                CalendarNavControlSidebar: true,
                CalendarPaneVertical: true,
                CalendarPaneHorizontal: true,
                CalendarPaneMobile: true,
                EventsCalendar: true,
            },
            mocks: {
                $page: {
                    props: {
                        currentUser: { data: { id: 1, isPastor: false } },
                        settings,
                        labels: {
                            pastor: 'Pfarrer:in',
                            organist: 'Organist:in',
                            sacristan: 'Mesner:in',
                        },
                    },
                },
                /**
                 * Stellt den Kalender-API-Mock für den Test bereit.
                 */
                $api: () => calendarApi,
            },
        },
    })
}

describe('Calendar page target mode loading', () => {
    it('does not eagerly load people and ministries on mount', () => {
        mountCalendarPage()
        expect(calendarApi.get).not.toHaveBeenCalled()
    })

    it('loads helper data only when target mode is opened', async () => {
        calendarApi.get
            .mockResolvedValueOnce({ data: { users: [{ id: 1, name: 'Test User' }], teams: [] } })
            .mockResolvedValueOnce({ data: [{ category: 'Lektor:in' }] })

        const wrapper = mountCalendarPage()
        wrapper.vm.toggleTargetMode(true)
        await Promise.resolve()
        await Promise.resolve()

        expect(calendarApi.get).toHaveBeenNthCalledWith(1, '/api.people.select')
        expect(calendarApi.get).toHaveBeenNthCalledWith(2, '/api.ministries.list')
        expect(wrapper.vm.showTargetModeModal).toBe(true)
    })
})

describe('Calendar page event calendar selection', () => {
    it('restores a saved multi-calendar selection on mount', () => {
        const wrapper = mountCalendarPage(
            {
                calendars: [
                    { id: 'events-1', name: 'Kalender 1' },
                    { id: 'events-2', name: 'Kalender 2' },
                ],
            },
            { calendar_select: ['events-1', 'events-2'] },
        )

        expect(wrapper.vm.selectedCalendar).toEqual(['events-1', 'events-2'])
    })

    it('preserves an explicitly empty selection and drops unavailable calendars', () => {
        const props = {
            calendars: [
                { id: 'events-1', name: 'Kalender 1' },
                { id: 'events-2', name: 'Kalender 2' },
            ],
        }

        expect(mountCalendarPage(props, { calendar_select: [] }).vm.selectedCalendar).toEqual([])
        expect(
            mountCalendarPage(props, { calendar_select: ['events-2', 'unavailable'] }).vm
                .selectedCalendar,
        ).toEqual(['events-2'])
    })

    it('uses the first available calendar only before a preference has been saved', () => {
        const wrapper = mountCalendarPage({
            calendars: [
                { id: 'events-1', name: 'Kalender 1' },
                { id: 'events-2', name: 'Kalender 2' },
            ],
        })

        expect(wrapper.vm.selectedCalendar).toEqual(['events-1'])
    })
})
