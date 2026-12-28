import { shallowMount } from '@vue/test-utils'
import AttendanceTab from '@/components/ServiceEditor/tabs/AttendanceTab.vue'

/**
 * Erzeugt einen Beispiel-Gottesdienst für den Sitzungsteilnehmer-Tab.
 *
 * @returns {Record<string, unknown>} Gottesdienstobjekt.
 */
const makeService = () => ({
    id: 12,
    city: { id: 3 },
    ministriesByCategory: {
        Vorsitz: [],
        Protokoll: [],
    },
})

describe('AttendanceTab', () => {
    it('ergänzt und entfernt Rollen im gemeinsamen Gottesdienstobjekt', () => {
        const service = makeService()
        const wrapper = shallowMount(AttendanceTab, {
            props: { service },
        })

        wrapper.vm.addRow()
        expect(service.ministriesByCategory).toHaveProperty('Neuer Dienst')
        expect(wrapper.vm.myService.ministriesByCategory).toHaveProperty('Neuer Dienst')

        wrapper.vm.deleteRow('Neuer Dienst')
        expect(service.ministriesByCategory).not.toHaveProperty('Neuer Dienst')
    })
})
