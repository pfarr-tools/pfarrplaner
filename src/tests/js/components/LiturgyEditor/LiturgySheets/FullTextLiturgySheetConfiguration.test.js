import { mount } from '@vue/test-utils'
import FullTextLiturgySheetConfiguration from '@/components/LiturgyEditor/LiturgySheets/FullTextLiturgySheetConfiguration.vue'
import FullTextSongSheetConfiguration from '@/Pages/Liturgy/LiturgySheets/FullTextSongSheetConfiguration.vue'

/** Minimaler Ersatz für FormCheck, der den gebundenen Wert sichtbar macht. */
const formCheckStub = {
    name: 'FormCheck',
    props: ['modelValue', 'name', 'label'],
    emits: ['update:modelValue'],
    template:
        '<input type="checkbox" :name="name" :checked="Boolean(modelValue)" @change="$emit(\'update:modelValue\', $event.target.checked ? 1 : 0)" />',
}

/** Mountet eine Konfigurationskomponente mit stabilen Stubs. */
function mountConfiguration(component, props) {
    return mount(component, {
        props,
        global: {
            stubs: {
                FormCheck: formCheckStub,
                LiturgySheetConfigurationForm: { template: '<form><slot /></form>' },
                LiturgySheetConfigurationLayout: { template: '<div><slot /></div>' },
            },
        },
    })
}

/** Liefert eine frische Konfiguration mit abweichenden Werten für QR und Lesungen. */
function makeConfig() {
    return {
        includeSongTexts: 1,
        includeFullReadings: 0,
        includeQR: 1,
        includeRecipients: 1,
        pageNumbers: 1,
    }
}

/** Gemeinsame Prüfung der beiden Volltext-Konfigurationsoberflächen. */
function expectIndependentCheckboxes(wrapper) {
    const readings = wrapper.find('input[name="config[includeFullReadings]"]')
    const qr = wrapper.find('input[name="config[includeQR]"]')

    expect(readings.exists()).toBe(true)
    expect(qr.exists()).toBe(true)
    expect(readings.element.checked).toBe(false)
    expect(qr.element.checked).toBe(true)
}

describe('Volltext-Konfiguration', () => {
    it('binds the QR checkbox in the dialog to includeQR', async () => {
        const config = makeConfig()
        const wrapper = mountConfiguration(FullTextLiturgySheetConfiguration, {
            service: { city: { hasKonfiAppKey: true } },
            sheet: { config },
        })

        expectIndependentCheckboxes(wrapper)

        await wrapper.find('input[name="config[includeQR]"]').setValue(false)

        expect(wrapper.vm.myConfig.includeQR).toBe(0)
        expect(wrapper.vm.myConfig.includeFullReadings).toBe(0)
    })

    it('binds the QR checkbox on the configuration page to includeQR', async () => {
        const config = makeConfig()
        const wrapper = mountConfiguration(FullTextSongSheetConfiguration, {
            service: {
                city: { hasKonfiAppKey: true },
                konfiapp_event_qr: 'test-code',
                slug: 'test',
            },
            sheetConfig: { key: 'FullText', title: 'Volltext' },
            config,
        })

        expectIndependentCheckboxes(wrapper)

        await wrapper.find('input[name="config[includeQR]"]').setValue(false)

        expect(wrapper.vm.myConfig.includeQR).toBe(0)
        expect(wrapper.vm.myConfig.includeFullReadings).toBe(0)
    })
})
