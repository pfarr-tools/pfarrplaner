import { mount } from '@vue/test-utils'
import FormBibleReferenceInput from '@/components/Ui/forms/FormBibleReferenceInput.vue'

/** Defines tests for preserving user-entered Bible references. */
function defineBibleReferenceInputTests() {
    /** Mounts the input with a minimal Bible-version page context. */
    function mountReferenceInput() {
        return mount(FormBibleReferenceInput, {
            props: { modelValue: '', noVersion: true },
            global: {
                mocks: {
                    $page: { props: { bible: { versions: ['LUT'] }, errors: {} } },
                },
            },
        })
    }

    /** Keeps typed characters and a trailing book-name space stable across v-model updates. */
    async function preservesTypedReferenceCharacters() {
        const wrapper = mountReferenceInput()
        const input = wrapper.find('input[type="text"]')

        for (const value of ['J', 'Jo', 'Joh', 'Joh ']) {
            await input.setValue(value)
            const emittedValue = wrapper.emitted('update:modelValue').at(-1)[0]
            await wrapper.setProps({ modelValue: emittedValue })

            expect(input.element.value).toBe(value)
        }

        expect(wrapper.emitted('update:modelValue').at(-1)[0]).toBe('Joh  [LUT]')
    }

    it('preserves input spacing while typing', preservesTypedReferenceCharacters)
}

describe('FormBibleReferenceInput', defineBibleReferenceInputTests)

/** Defines tests for the user-configured default Bible translation. */
function defineDefaultTranslationTests() {
    /** Mounts the input with the given versions and user settings. */
    function mountWithSettings(versions, settings) {
        return mount(FormBibleReferenceInput, {
            props: { modelValue: '' },
            global: {
                mocks: {
                    $page: { props: { bible: { versions }, settings, errors: {} } },
                },
            },
        })
    }

    /** Uses the configured translation for a newly entered reference. */
    async function usesPreferredTranslation() {
        const wrapper = mountWithSettings(['LUT', 'BB'], { bibleTranslation: 'BB' })
        await wrapper.find('input[type="text"]').setValue('1.Mose 1,1')

        expect(wrapper.emitted('update:modelValue').at(-1)[0]).toBe('1.Mose 1,1 [BB]')
    }

    /** Falls back to the first configured translation for unknown settings. */
    async function fallsBackToFirstTranslation() {
        const wrapper = mountWithSettings(['LUT', 'BB'], { bibleTranslation: 'UNKNOWN' })
        await wrapper.find('input[type="text"]').setValue('1.Mose 1,1')

        expect(wrapper.emitted('update:modelValue').at(-1)[0]).toBe('1.Mose 1,1 [LUT]')
    }

    it('uses the preferred translation for new references', usesPreferredTranslation)
    it('falls back to the first configured translation', fallsBackToFirstTranslation)
}

describe('FormBibleReferenceInput default translation', defineDefaultTranslationTests)
