import { shallowMount } from '@vue/test-utils'
import CCTab from '@/components/ServiceEditor/tabs/CCTab.vue'

/**
 * Erzeugt einen Beispiel-Gottesdienst für den Kinderkirche-Tab.
 *
 * @returns {Record<string, unknown>} Gottesdienstobjekt.
 */
const makeService = () => ({
    cc: false,
    cc_alt_time: '10:30:00',
    cc_location: null,
    cc_lesson: '',
    cc_staff: '',
    timeText: '10:00',
})

describe('CCTab', () => {
    it('schreibt Änderungen in das gemeinsame Gottesdienstobjekt', () => {
        const service = makeService()
        const wrapper = shallowMount(CCTab, {
            props: { service },
        })

        expect(service.cc_alt_time).toBe('10:30')
        wrapper.vm.myService.cc = true
        wrapper.vm.myService.cc_lesson = 'Gleichnis vom verlorenen Schaf'

        expect(service.cc).toBe(true)
        expect(service.cc_lesson).toBe('Gleichnis vom verlorenen Schaf')
    })
})
