import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import StreamingTab from '@/components/HomeScreen/StreamingTab.vue'

describe('StreamingTab', () => {
    it('shows copyable troubleshooter links for all visible cities at the top', () => {
        const wrapper = mount(StreamingTab, {
            props: {
                count: 0,
                services: [],
                streams: [],
                troubleshooters: [
                    {
                        city: 'Musterstadt',
                        url: 'https://example.test/streaming/Musterstadt?signature=abc',
                    },
                    {
                        city: 'Beispielhausen',
                        url: 'https://example.test/streaming/Beispielhausen?signature=def',
                    },
                ],
            },
        })

        const links = wrapper.findAll('a.streaming-troubleshooter-link')
        expect(links).toHaveLength(2)
        expect(links[0].attributes('href')).toBe(
            'https://example.test/streaming/Musterstadt?signature=abc',
        )
        expect(links[0].text()).toContain('Musterstadt')
        expect(links[1].text()).toContain('Beispielhausen')

        const firstChild = wrapper.element.firstElementChild
        expect(firstChild?.classList.contains('streaming-troubleshooters')).toBe(true)
        expect(firstChild?.querySelectorAll('a.streaming-troubleshooter-link')).toHaveLength(2)
        expect(wrapper.text()).toContain(
            'Zur Zeit gibt es keine Gottesdienste, die gestreamt werden könnten.',
        )
    })
})
