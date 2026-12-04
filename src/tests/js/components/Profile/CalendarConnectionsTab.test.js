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
})
