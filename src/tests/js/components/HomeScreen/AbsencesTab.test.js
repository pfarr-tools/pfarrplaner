import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import AbsencesTab from '@/components/HomeScreen/AbsencesTab.vue'

describe('AbsencesTab', () => {
    it('formats serialized poolmaster ranges as dates', () => {
        const wrapper = mount(AbsencesTab, {
            props: {
                user: { pools: [1] },
                masteredPools: [
                    {
                        start: '2026-04-03T00:00:00.000000Z',
                        end: '2026-04-07T00:00:00.000000Z',
                        pool: { name: 'Kirchenmusik' },
                    },
                ],
            },
            global: {
                mocks: {
                    /**
                     * Liefert eine harmlose URL für die Routen im Template.
                     *
                     * @returns {string} Eine leere Test-URL.
                     */
                    route: () => '#',
                },
            },
        })

        expect(wrapper.text()).toContain('03.04.2026 - 07.04.2026')
        expect(wrapper.text()).not.toContain('Invalid Date')
    })
})
