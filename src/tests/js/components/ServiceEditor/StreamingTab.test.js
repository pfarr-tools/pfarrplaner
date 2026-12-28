import { flushPromises, shallowMount } from '@vue/test-utils'
import StreamingTab from '@/components/ServiceEditor/tabs/StreamingTab.vue'

/**
 * Erzeugt einen Beispiel-Gottesdienst für den Streaming-Tab.
 *
 * @param {Record<string, unknown>} overrides Abweichende Felder.
 * @returns {Record<string, unknown>} Gottesdienstobjekt.
 */
const makeService = (overrides = {}) => ({
    id: 42,
    youtube_url: '',
    city: { hasGoogleToken: true, default_offering_url: 'https://example.org/spenden' },
    ...overrides,
})

describe('StreamingTab', () => {
    it('verwendet das gemeinsame Gottesdienstobjekt des Editors', () => {
        const service = makeService()
        const wrapper = shallowMount(StreamingTab, {
            props: { service },
        })

        wrapper.vm.myService.youtube_url = 'https://youtu.be/manuell'
        expect(service.youtube_url).toBe('https://youtu.be/manuell')
    })

    it('schreibt die angelegte YouTube-Adresse in das Gottesdienstobjekt', async () => {
        const service = makeService()
        window.axios.get.mockResolvedValueOnce({
            data: { url: 'https://youtu.be/neu123' },
        })
        const wrapper = shallowMount(StreamingTab, {
            props: { service },
        })

        wrapper.vm.createLivestream()
        await flushPromises()

        expect(window.axios.get).toHaveBeenCalledWith('/broadcast.create')
        expect(service.youtube_url).toBe('https://youtu.be/neu123')
        expect(wrapper.vm.myService.youtube_url).toBe('https://youtu.be/neu123')
    })
})
