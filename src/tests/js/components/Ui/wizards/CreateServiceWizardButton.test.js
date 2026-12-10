import { mount } from '@vue/test-utils'
import CreateServiceWizardButton from '@/components/Ui/wizards/CreateServiceWizardButton.vue'

const singleCity = [{ id: 1, name: 'Albstadt' }]
const multiCities = [
    { id: 1, name: 'Albstadt' },
    { id: 2, name: 'Balingen' },
]

describe('CreateServiceWizardButton', () => {
    it('renders an inertia-link (stubbed as <a>) for a single city', () => {
        const w = mount(CreateServiceWizardButton, {
            props: { cities: singleCity, date: '2024-06-09' },
        })
        expect(w.find('a').exists()).toBe(true)
        expect(w.find('.dropdown').exists()).toBe(false)
    })
    it('renders a dropdown for multiple cities', () => {
        const w = mount(CreateServiceWizardButton, {
            props: { cities: multiCities, date: '2024-06-09' },
        })
        expect(w.find('.dropdown').exists()).toBe(true)
    })
    it('renders one dropdown item per city', () => {
        const w = mount(CreateServiceWizardButton, {
            props: { cities: multiCities, date: '2024-06-09' },
        })
        const items = w.findAll('.dropdown-item')
        expect(items).toHaveLength(3)
        expect(items[0].text()).toBe('Albstadt')
        expect(items[1].text()).toBe('Balingen')
        expect(items[2].text()).toBe('Mehrere Gottesdienste auf einmal anlegen...')
    })
    it('renders a separator before the multiple services link', () => {
        const w = mount(CreateServiceWizardButton, {
            props: { cities: multiCities, date: '2024-06-09' },
        })
        expect(w.find('.dropdown-divider').exists()).toBe(true)
    })
    it('links to the multiple services input from the dropdown', () => {
        const w = mount(CreateServiceWizardButton, {
            props: { cities: multiCities, date: '2024-06-09' },
        })
        const items = w.findAll('.dropdown-item')
        expect(items[2].attributes('href')).toBe('/inputs.setup')
    })
    it('uses custom title when title prop is set', () => {
        const w = mount(CreateServiceWizardButton, {
            props: { cities: singleCity, date: '2024-06-09', title: 'Veranstaltung anlegen' },
        })
        expect(w.text()).toContain('Veranstaltung anlegen')
    })
    it('applies btn-primary class when type=primary', () => {
        const w = mount(CreateServiceWizardButton, {
            props: { cities: singleCity, date: '2024-06-09', type: 'primary' },
        })
        expect(w.find('.btn').classes()).toContain('btn-primary')
    })
    it('createNewEntry calls $inertia.get for service.create without events', () => {
        const inertiaGet = vi.fn()
        const w = mount(CreateServiceWizardButton, {
            props: { cities: multiCities, date: '2024-06-09' },
            global: {
                mocks: { $inertia: { get: inertiaGet }, route: vi.fn((name) => `/${name}`) },
            },
        })
        w.vm.createNewEntry(multiCities[0])
        expect(inertiaGet).toHaveBeenCalled()
    })
    it('createNewEntry calls $inertia.get for event.create when events=true', () => {
        const inertiaGet = vi.fn()
        const w = mount(CreateServiceWizardButton, {
            props: { cities: multiCities, date: '2024-06-09', events: true },
            global: {
                mocks: { $inertia: { get: inertiaGet }, route: vi.fn((name) => `/${name}`) },
            },
        })
        w.vm.createNewEntry(multiCities[0])
        expect(inertiaGet).toHaveBeenCalled()
    })
    it('formats myDate from date prop as YYYY-MM-DD', () => {
        const w = mount(CreateServiceWizardButton, {
            props: { cities: singleCity, date: '2024-06-09' },
        })
        expect(w.vm.myDate).toBe('2024-06-09')
    })
    it.each([null, 'Invalid Date'])('does not format an invalid date prop (%s)', (date) => {
        const w = mount(CreateServiceWizardButton, {
            props: { cities: singleCity, date },
        })

        expect(w.vm.myDate).toBeNull()
        expect(w.find('a').attributes('href')).not.toContain('Invalid Date')
    })
    it('does not pass an invalid date to the event route', () => {
        const inertiaGet = vi.fn()
        const route = vi.fn((name) => `/${name}`)
        vi.stubGlobal('route', route)
        const w = mount(CreateServiceWizardButton, {
            props: { cities: multiCities, date: null, events: true },
            global: { mocks: { $inertia: { get: inertiaGet }, route } },
        })

        w.vm.createNewEntry(multiCities[0])

        expect(route).toHaveBeenCalledWith('event.create', {
            filter: 'city:1',
            date: null,
        })
    })
})
