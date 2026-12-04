import { flushPromises, mount } from '@vue/test-utils'
import { vi } from 'vitest'

const axiosModuleClient = vi.hoisted(() => ({
    get: vi.fn(),
}))

vi.mock('axios', () => ({ default: axiosModuleClient }))

describe('BibleReference', () => {
    it('loads the Bible text when its module is evaluated before the global Axios client', async () => {
        const initializedAxios = window.axios
        window.axios = undefined

        const { default: BibleReference } =
            await import('@/components/LiturgyEditor/Elements/BibleReference.vue')

        const runtimeAxiosClient = {
            get: vi.fn().mockResolvedValue({
                data: {
                    text: 'Denn also hat Gott die Welt geliebt.',
                    reference: { correctedReference: 'Johannes 3,16' },
                },
            }),
        }
        window.axios = runtimeAxiosClient

        axiosModuleClient.get.mockResolvedValue({
            data: {
                text: 'Denn also hat Gott die Welt geliebt.',
                reference: { correctedReference: 'Johannes 3,16' },
            },
        })

        const wrapper = mount(BibleReference, {
            props: {
                perikope: { Bibelstelle: 'Johannes 3,16', URL: null },
            },
        })
        await flushPromises()

        expect(runtimeAxiosClient.get).toHaveBeenCalledWith('/bible.text')
        expect(wrapper.attributes('title')).toBe('Denn also hat Gott die Welt geliebt.')
        expect(window.route).toHaveBeenCalledWith('bible.text', {
            reference: 'Johannes 3,16',
        })

        window.axios = initializedAxios
    })
})
