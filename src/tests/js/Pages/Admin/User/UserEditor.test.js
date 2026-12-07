import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import UserEditor from '@/Pages/Admin/User/UserEditor.vue'

afterEach(() => {
    vi.unstubAllGlobals()
})

describe('UserEditor home screen setting', () => {
    it('loads the saved start page and includes a changed value in the save request', async () => {
        const patch = vi.fn()
        vi.stubGlobal('route', (_name, userId) => `/admin/benutzer/${userId}`)
        const wrapper = mount(UserEditor, {
            props: {
                user: {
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
                },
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
                    $page: { props: { flash: {} } },
                },
                stubs: {
                    'admin-layout': { template: '<div><slot /></div>' },
                    Tabs: { template: '<div><slot /></div>' },
                    Tab: { template: '<div><slot /></div>' },
                    TabHeaders: true,
                    TabHeader: true,
                    SaveButton: true,
                    NavButton: true,
                    FormInput: true,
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
                    FormGroup: {
                        template:
                            '<div><slot :field-id="\'homeScreenInput\'" :described-by="undefined" /></div>',
                    },
                    draggable: true,
                },
            },
        })

        const homeScreen = wrapper.find('select[name="homeScreen"]')
        expect(homeScreen.element.value).toBe('route:calendar')

        await homeScreen.setValue('homescreen:configurable')
        wrapper.vm.saveUser()

        expect(patch).toHaveBeenCalledOnce()
        expect(patch.mock.calls[0][1].settings.homeScreen).toBe('homescreen:configurable')
    })
})
