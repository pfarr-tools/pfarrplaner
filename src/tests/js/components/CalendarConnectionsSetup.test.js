import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import Setup from '@/Pages/CalendarConnections/Setup.vue'

describe('CalendarConnections setup form', () => {
    it('posts a new connection without showing a delete action', () => {
        const post = vi.fn()
        const patch = vi.fn()
        const wrapper = mount(Setup, {
            props: {
                calendarConnection: { title: '', include_vacations: 0 },
                cities: [{ id: 4, name: 'Beispielstadt' }],
            },
            global: { mocks: { $inertia: { post, patch } } },
        })

        wrapper.vm.saveConnection()

        expect(post).toHaveBeenCalledWith(
            '/calendarConnection.store',
            expect.objectContaining({ title: '', cities: { 4: { connection_type: 0 } } }),
        )
        expect(patch).not.toHaveBeenCalled()
        expect(wrapper.find('button.btn-danger').exists()).toBe(false)
    })

    it('patches an existing connection', () => {
        const post = vi.fn()
        const patch = vi.fn()
        const wrapper = mount(Setup, {
            props: {
                calendarConnection: { id: 7, title: 'Gemeindekalender', include_vacations: 0 },
                cities: [],
            },
            global: { mocks: { $inertia: { post, patch } } },
        })

        wrapper.vm.saveConnection()

        expect(patch).toHaveBeenCalledWith(
            '/calendarConnection.update',
            expect.objectContaining({ id: 7, title: 'Gemeindekalender', cities: {} }),
        )
        expect(post).not.toHaveBeenCalled()
    })
})
