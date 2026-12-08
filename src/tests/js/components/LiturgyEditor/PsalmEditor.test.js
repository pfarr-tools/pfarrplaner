import { flushPromises, mount } from '@vue/test-utils'
import { vi } from 'vitest'
import PsalmEditor from '@/components/LiturgyEditor/Editors/PsalmEditor.vue'

/**
 * Erzeugt ein Psalm-Element für Tests.
 */
const element = () => ({
    id: 1,
    title: 'Psalmgebet',
    data_type: 'psalm',
    data: {
        psalm: {
            id: 7,
            title: 'Psalm 23',
            intro: '',
            text: 'Der Herr ist mein Hirte.',
            copyrights: '',
            songbook: '',
            songbook_abbreviation: '',
            reference: '',
        },
    },
})

/**
 * Mountet den PsalmEditor mit einer Antwort der Psalm-Bibliothek.
 *
 * @param {ReturnType<typeof element>} editorElement Das zu bearbeitende Ablauf-Element.
 * @returns {import('@vue/test-utils').VueWrapper} Der gemountete PsalmEditor.
 */
const mountEditor = (editorElement) => {
    /**
     * Liefert den Psalm für den Editor-Test.
     *
     * @returns {Promise<{ data: Array<{ id: number, title: string, text: string }> }>}
     */
    const getPsalms = () =>
        Promise.resolve({
            data: [{ id: 7, title: 'Psalm 23', text: 'Der Herr ist mein Hirte.' }],
        })
    vi.stubGlobal('route', () => '/api/psalms')

    return mount(PsalmEditor, {
        props: { element: editorElement, service: {} },
        global: {
            stubs: {
                FormInput: true,
                FormSelectize: {
                    name: 'FormSelectize',
                    props: ['modelValue', 'options'],
                    template: '<div />',
                },
                FormTextarea: true,
                TextStats: true,
                Nl2br: true,
            },
            mocks: {
                /**
                 * Mockt den API-Dienst zum Laden der Psalmen.
                 */
                $api: () => ({ get: getPsalms }),
            },
        },
    })
}

describe('PsalmEditor', () => {
    it('shows the saved psalm when the editor opens', async () => {
        const source = element()
        source.data.psalm = {
            id: 7,
            title: 'Psalm 23',
            text: 'Der Herr ist mein Hirte.',
        }
        const wrapper = mountEditor(source)

        await flushPromises()
        const psalmSelect = wrapper.findComponent({ name: 'FormSelectize' })

        expect(psalmSelect.props('modelValue')).toBe(7)
    })

    it('updates the element passed by DetailsPane so the PATCH contains a new psalm', async () => {
        const source = element()
        source.data.psalm = null
        const wrapper = mountEditor(source)

        await flushPromises()

        wrapper.vm.editedElement.data.psalm.title = 'Neuer Psalm'
        wrapper.vm.editedElement.data.psalm.text = 'Ein neuer Psalmtext.'

        expect(source.data.psalm).toMatchObject({
            title: 'Neuer Psalm',
            text: 'Ein neuer Psalmtext.',
        })
    })
})
