import { describe, expect, it } from 'vitest'
import HomeScreen from '@/Pages/HomeScreen.vue'

describe('HomeScreen', () => {
    it('keeps numerically enabled wizard buttons from the saved settings', () => {
        const data = HomeScreen.data.call({
            settings: {
                homeScreenConfig: { wizardButtons: 1 },
                homeScreenTabsConfig: { tabs: [] },
            },
            activeTab: '',
            tabTitles: {},
        })

        expect(data.config.wizardButtons).toBe(1)
    })
})
