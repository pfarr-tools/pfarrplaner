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
const mountEditor = (city = secretCity(), props = {}) => {
    const inertia = {
        post: vi.fn(),
        patch: vi.fn(),
        delete: vi.fn(),
    }
    const wrapper = shallowMount(CityEditor, {
        props: { city, ...props },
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

    it('öffnet die Google-OAuth-Route mit Rücksprung in den Gemeinde-Editor', () => {
        const originalLocation = window.location
        delete window.location
        window.location = { href: '' }
        vi.mocked(window.route).mockImplementation((name, parameters = {}) => {
            if (name === 'admin.city.edit') return '/admin/kirchengemeinde/7'
            if (name === 'google-auth') {
                return `/google/auth/city?city=${parameters.city}&nextStep=${encodeURIComponent(parameters.nextStep)}`
            }
            return `/${name}`
        })

        try {
            const { wrapper } = mountEditor(secretCity(), { googleConfigured: true })
            expect(wrapper.vm.googleAuthAvailable).toBe(true)
            expect(wrapper.vm.googleAuthLabel).toBe('Google neu verbinden')

            wrapper.vm.authenticateGoogle()

            expect(window.location.href).toBe(
                '/google/auth/city?city=7&nextStep=%2Fadmin%2Fkirchengemeinde%2F7',
            )
            expect(window.route).toHaveBeenCalledWith('admin.city.edit', { modelId: 7 }, false)
            expect(window.route).toHaveBeenCalledWith('google-auth', {
                city: 7,
                nextStep: '/admin/kirchengemeinde/7',
            })
        } finally {
            window.location = originalLocation
            vi.mocked(window.route).mockImplementation((name) => `/${name}`)
        }
    })

    it('blendet die Google-OAuth-Schaltfläche ohne Integration oder Ortsbindung aus', () => {
        const { wrapper } = mountEditor(secretCity(), { googleConfigured: false })
        expect(wrapper.vm.googleAuthAvailable).toBe(false)

        const { wrapper: orgWrapper } = mountEditor(
            { ...secretCity(), is_org: true },
            { googleConfigured: true },
        )
        expect(orgWrapper.vm.googleAuthAvailable).toBe(false)
    })

    it('zeigt den Verbindungsstatus und Ladefehler im Streaming-Hinweis an', () => {
        const { wrapper: unconfigured } = mountEditor(secretCity(), {
            googleConfigured: false,
        })
        expect(unconfigured.vm.googleConnectionHint.type).toBe('secondary')

        const { wrapper: missing } = mountEditor(
            { ...secretCity(), hasGoogleToken: false },
            { googleConfigured: true },
        )
        expect(missing.vm.googleConnectionHint.type).toBe('info')

        const { wrapper: failed } = mountEditor(secretCity(), {
            googleConfigured: true,
            youtubeStreamsError: true,
        })
        expect(failed.vm.googleConnectionHint.type).toBe('warning')

        const { wrapper: connected } = mountEditor(secretCity(), { googleConfigured: true })
        expect(connected.vm.googleConnectionHint.type).toBe('success')
        expect(connected.vm.googleConnectionHint.text).toContain('verbunden')
    })
})
