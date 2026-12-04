import { mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import RichText from '@/components/Ui/elements/RichText.vue'

describe('RichText', () => {
    it('zeigt bereinigtes HTML standardmäßig in einem span an', async () => {
        const wrapper = mount(RichText, { props: { html: '<strong>Mit Abendmahl</strong>' } })
        await nextTick()

        expect(wrapper.element.tagName).toBe('SPAN')
        expect(wrapper.html()).toContain('<strong>Mit Abendmahl</strong>')
    })

    it('entfernt Skripte aus dem übergebenen HTML', async () => {
        const wrapper = mount(RichText, {
            props: { html: '<script>alert(1)</script><b>Sicher</b>' },
        })
        await nextTick()

        expect(wrapper.html()).not.toContain('<script>')
        expect(wrapper.text()).toContain('Sicher')
    })

    it('verwendet das übergebene Tag', async () => {
        const wrapper = mount(RichText, { props: { html: 'Text', tag: 'div' } })
        await nextTick()

        expect(wrapper.element.tagName).toBe('DIV')
        expect(wrapper.text()).toContain('Text')
    })
})
