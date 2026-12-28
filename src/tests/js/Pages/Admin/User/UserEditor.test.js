import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import UserEditor from '@/Pages/Admin/User/UserEditor.vue'

afterEach(() => {
    vi.unstubAllGlobals()
})

const baseUser = {
    id: 42,
    isOfficialUser: true,
    home_cities: [],
    parishes: [],
    roles: [],
    cities: [],
    writable_cities: [],
    admin_cities: [],
    vacation_admins: [],
    vacation_approvers: [],
    visible_pools: [],
}

/**
 * Mounts the user editor with stubbed layout components.
 *
 * @param {{ pageProps?: Record<string, unknown>, showRealForm?: boolean }} options Mount options.
 * @returns {import('@vue/test-utils').VueWrapper} Mounted editor.
 */
function mountUserEditor(options = {}) {
    const patch = vi.fn()
    /** @type {Record<string, unknown>} */
    const stubs = {
        'admin-layout': { template: '<div><slot name="navbar-left" /><slot /></div>' },
        Tabs: { template: '<div><slot /></div>' },
        Tab: { template: '<div><slot /></div>' },
        TabHeaders: true,
        TabHeader: true,
        SaveButton: true,
        NavButton: true,
        FormTextarea: true,
        FormImageAttacher: true,
        FormCheck: true,
        FormSelectize: true,
        FakeTable: true,
        CityPermissionToggle: true,
        TwoFactorRecoveryPanel: true,
        ManualLoginLinkControl: true,
        PeopleSelect: true,
        VueJsonPretty: true,
        draggable: true,
    }
    if (!options.showRealForm) {
        stubs.FormInput = true
        stubs.FormGroup = {
            template:
                '<div><slot :field-id="\'homeScreenInput\'" :described-by="undefined" /></div>',
        }
    }

    return {
        patch,
        wrapper: mount(UserEditor, {
            props: {
                user: { ...baseUser },
                settings: {
                    homeScreen: 'route:calendar',
                    homeScreenConfig: {},
                    homeScreenTabsConfig: { tabs: [] },
                },
                modules: {
                    default: [{ title: 'Kalender', defaultRoute: 'calendar' }],
                },
            },
            global: {
                mocks: {
                    $inertia: { patch },
                    $page: { props: { flash: {}, ...(options.pageProps ?? {}) } },
                },
                stubs,
            },
        }),
    }
}

describe('UserEditor', () => {
    it('loads the saved start page and includes a changed value in the save request', async () => {
        vi.stubGlobal('route', (_name, userId) => `/admin/benutzer/${userId}`)
        const { wrapper, patch } = mountUserEditor()

        const homeScreen = wrapper.find('select[name="homeScreen"]')
        expect(homeScreen.element.value).toBe('route:calendar')

        await homeScreen.setValue('homescreen:configurable')
        wrapper.vm.saveUser()

        expect(patch).toHaveBeenCalledOnce()
        expect(patch.mock.calls[0][1].settings.homeScreen).toBe('homescreen:configurable')
    })

    it('shows an email validation error on the email field', () => {
        const { wrapper } = mountUserEditor({
            showRealForm: true,
            pageProps: { errors: { email: 'Die E-Mail-Adresse ist bereits vergeben.' } },
        })

        const emailInput = wrapper.find('input[name="email"]')
        expect(emailInput.classes()).toContain('is-invalid')
        expect(wrapper.text()).toContain('Die E-Mail-Adresse ist bereits vergeben.')
    })
})
