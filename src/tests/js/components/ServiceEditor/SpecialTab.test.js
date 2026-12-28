import { shallowMount } from '@vue/test-utils'
import { nextTick } from 'vue'
import SpecialTab from '@/components/ServiceEditor/tabs/SpecialTab.vue'

/**
 * Erzeugt einen Beispiel-Gottesdienst für den Spezial-Tab.
 *
 * @returns {Record<string, unknown>} Gottesdienstobjekt.
 */
const makeService = () => ({
    baptism: false,
    eucharist: false,
    title: '',
    description: '',
    announcements: '',
    internal_remarks: '',
    tags: [],
    service_groups: [],
})

describe('SpecialTab', () => {
    it('schreibt Änderungen in das gemeinsame Gottesdienstobjekt', async () => {
        const service = makeService()
        const wrapper = shallowMount(SpecialTab, {
            props: { service },
        })

        wrapper.vm.myService.title = 'Neuer Titel'
        await nextTick()

        expect(service.title).toBe('Neuer Titel')
        expect(wrapper.emitted('update:service')).toBeTruthy()
    })
})
