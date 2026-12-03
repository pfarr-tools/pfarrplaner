import { shallowMount } from '@vue/test-utils'
import { vi } from 'vitest'
import CityEditor from '@/Pages/Admin/City/Editor.vue'

/**
 * Erzeugt eine Gemeinde mit den alten Geheimnisfeldern und den neuen Flags.
 *
 * @returns {Record<string, unknown>} Beispielgemeinde für die Props.
 */
const secretCity = () => ({
    id: 7,
    name: 'Mustergemeinde',
    hasGoogleToken: true,
    hasKonfiAppKey: true,
    hasCommuniAppToken: true,
    konfiapp_apikey: 'alter-konfi-schluessel',
    communiapp_token: 'alter-communi-token',
    google_access_token: 'google-access-token',
    google_refresh_token: 'google-refresh-token',
    op_customer_key: 'op-kunden-schluessel',
    op_customer_token: 'op-kunden-token',
})

/**
 * Erzeugt einen isolierten API-Mock ohne Netzwerkzugriff.
 *
 * @returns {{get: Function}} Gemockter API-Client.
 */
const apiMock = () => ({ get: vi.fn().mockResolvedValue({ data: {} }) })

/**
 * Mountet den Gemeinde-Editor mit einem isolierten Inertia-Mock.
 *
 * @param {Record<string, unknown>} city Gemeinde aus den Props.
 * @returns {{wrapper: import('@vue/test-utils').VueWrapper, inertia: object}} Testumgebung.
 */
const mountEditor = (city = secretCity()) => {
    const inertia = {
        post: vi.fn(),
        patch: vi.fn(),
        delete: vi.fn(),
    }
    const wrapper = shallowMount(CityEditor, {
        props: { city },
        global: {
            mocks: {
                $api: apiMock,
                $inertia: inertia,
            },
        },
    })
    return { wrapper, inertia }
}

describe('City Editor Integration secrets', () => {
    it('übernimmt keine Secrets aus den Props in das bearbeitbare Modell', () => {
        const { wrapper } = mountEditor()
        const keys = Object.keys(wrapper.vm.myCity)

        expect(keys).not.toContain('konfiapp_apikey')
        expect(keys).not.toContain('communiapp_token')
        expect(keys).not.toContain('google_access_token')
        expect(keys).not.toContain('google_refresh_token')
        expect(keys).not.toContain('op_customer_key')
        expect(keys).not.toContain('op_customer_token')
        expect(wrapper.vm.myCity.hasKonfiAppKey).toBe(true)
        expect(wrapper.vm.myCity.hasCommuniAppToken).toBe(true)
        expect(wrapper.vm.konfiAppKey).toBe('')
        expect(wrapper.vm.communiAppToken).toBe('')
    })

    it('sendet nur neu eingegebene Secrets', () => {
        const { wrapper, inertia } = mountEditor()
        wrapper.vm.konfiAppKey = 'neuer-konfi-schluessel'
        wrapper.vm.communiAppToken = 'neuer-communi-token'

        wrapper.vm.saveCity()

        expect(inertia.patch).toHaveBeenCalledOnce()
        const payload = inertia.patch.mock.calls[0][1]
        expect(payload.konfiapp_apikey).toBe('neuer-konfi-schluessel')
        expect(payload.communiapp_token).toBe('neuer-communi-token')
        expect(payload).not.toHaveProperty('google_access_token')
        expect(payload).not.toHaveProperty('google_refresh_token')
        expect(payload).not.toHaveProperty('op_customer_key')
        expect(payload).not.toHaveProperty('op_customer_token')
    })

    it('lässt bestehende Secrets unangetastet, wenn die Felder leer bleiben', () => {
        const { wrapper, inertia } = mountEditor()

        wrapper.vm.saveCity()

        const payload = inertia.patch.mock.calls[0][1]
        expect(payload).not.toHaveProperty('konfiapp_apikey')
        expect(payload).not.toHaveProperty('communiapp_token')
    })
})
