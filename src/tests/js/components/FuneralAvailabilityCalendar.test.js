import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import FuneralAvailabilityCalendar from '../../../resources/js/components/FuneralAvailabilityCalendar.vue'

const days = [
    { date: '2026-12-03', morning: true, local_standard: true, afternoon: true },
    { date: '2026-12-04', morning: true, local_standard: true, afternoon: true },
]

describe('FuneralAvailabilityCalendar', () => {
    it('toggles a manual time window without changing automatic restrictions', async () => {
        const wrapper = mount(FuneralAvailabilityCalendar, {
            props: {
                modelValue: days,
                editable: true,
                restrictions: { '2026-12-03': ['existing_service'] },
            },
        })

        const firstWindow = wrapper.find('tbody button')
        expect(firstWindow.classes()).toContain('btn-outline-secondary')
        await firstWindow.trigger('click')

        const updated = wrapper.emitted('update:modelValue')[0][0]
        expect(updated[0].morning).toBe(false)
        expect(updated[0].local_standard).toBe(true)
        expect(wrapper.text()).toContain('An diesem Tag ist bereits ein Gottesdienst eingetragen.')
    })

    it('provides a quick action that marks every time window available', async () => {
        const wrapper = mount(FuneralAvailabilityCalendar, {
            props: {
                modelValue: days.map((day) => ({ ...day, morning: false })),
                editable: true,
            },
        })

        await wrapper.get('button[aria-label="Alle Zeitfenster verfügbar setzen"]').trigger('click')
        expect(wrapper.emitted('update:modelValue')[0][0].every((day) => day.morning)).toBe(true)
    })
})
