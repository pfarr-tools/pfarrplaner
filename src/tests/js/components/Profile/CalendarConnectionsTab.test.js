import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import CalendarConnectionsTab from '@/components/Profile/Tabs/CalendarConnectionsTab.vue'

describe('CalendarConnectionsTab', () => {
    it('shows the create link when the route exists', () => {
        const hasRoute = vi.fn(() => true)
        vi.spyOn(window, 'route').mockImplementation((name) =>
            name ? `/${name}` : { has: hasRoute },
        )

        const wrapper = mount(CalendarConnectionsTab, {
            props: { user: {}, calendarConnections: [] },
            global: {
                stubs: {
                    'inertia-link': {
                        props: ['href'],
                        template: '<a data-testid="create-link" :href="href"><slot /></a>',
                    },
                },
            },
        })

        expect(hasRoute).toHaveBeenCalledWith('calendarConnection.create')
        expect(wrapper.get('[data-testid="create-link"]').attributes('href')).toBe(
            '/calendarConnection.create',
        )
    })

    it('disables the create action when the route does not exist', () => {
        const hasRoute = vi.fn(() => false)
        vi.spyOn(window, 'route').mockImplementation((name) =>
            name ? `/${name}` : { has: hasRoute },
        )

        const wrapper = mount(CalendarConnectionsTab, {
            props: { user: {}, calendarConnections: [] },
        })

        expect(hasRoute).toHaveBeenCalledWith('calendarConnection.create')
        expect(wrapper.find('inertia-link').exists()).toBe(false)
        expect(wrapper.get('button[disabled]').exists()).toBe(true)
    })

    it('uses the edit and delete routes for saved connections', async () => {
        const availableRoutes = new Set([
            'calendarConnection.create',
            'calendarConnection.edit',
            'calendarConnection.destroy',
        ])
        const hasRoute = vi.fn((name) => availableRoutes.has(name))
        const get = vi.fn()
        const deleteRequest = vi.fn()
        vi.spyOn(window, 'route').mockImplementation((name, parameters) =>
            name ? `/${name}/${parameters?.[0] ?? ''}` : { has: hasRoute },
        )

        const wrapper = mount(CalendarConnectionsTab, {
            props: {
                user: {},
                calendarConnections: [{ id: 7, title: 'Gemeindekalender', uri: '/calendar' }],
            },
            global: { mocks: { $inertia: { get, delete: deleteRequest } } },
        })

        await wrapper.get('button[title="Verbindung bearbeiten"]').trigger('click')
        expect(get).toHaveBeenCalledWith('/calendarConnection.edit/7')

        await wrapper.get('button[title="Verbindung löschen"]').trigger('click')
        expect(deleteRequest).toHaveBeenCalledWith('/calendarConnection.destroy/7')
    })
})
