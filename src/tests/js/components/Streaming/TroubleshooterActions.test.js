import { describe, expect, it, vi } from 'vitest'
import ActiveBroadcast from '@/components/Streaming/Troubleshooter/ActiveBroadcast.vue'
import ServiceActivator from '@/components/Streaming/Troubleshooter/ServiceActivator.vue'
import StreamActivator from '@/components/Streaming/Troubleshooter/StreamActivator.vue'

describe('Streaming troubleshooter signed actions', () => {
    it('posts the signed service activation URL supplied by the page', () => {
        const emit = vi.fn()
        const post = vi.fn()
        ServiceActivator.methods.activateServiceStream.call(
            {
                actionUrls: {
                    activateService: { 7: '/streaming/activateService/7?signature=abc' },
                },
                $emit: emit,
                $inertia: { post },
            },
            { id: 7 },
        )

        expect(emit).toHaveBeenCalledWith('close')
        expect(post).toHaveBeenCalledWith('/streaming/activateService/7?signature=abc')
    })

    it('does not post when no signed service URL is available', () => {
        const emit = vi.fn()
        const post = vi.fn()
        ServiceActivator.methods.activateServiceStream.call(
            {
                actionUrls: { activateService: {} },
                $emit: emit,
                $inertia: { post },
            },
            { id: 7 },
        )

        expect(emit).not.toHaveBeenCalled()
        expect(post).not.toHaveBeenCalled()
    })

    it('posts the signed broadcast activation URL supplied by the page', () => {
        const emit = vi.fn()
        const post = vi.fn()
        StreamActivator.methods.activateBroadcast.call(
            {
                actionUrls: { activateBroadcast: { 42: '/streaming/city/42?signature=def' } },
                $emit: emit,
                $inertia: { post },
            },
            { id: 42 },
        )

        expect(emit).toHaveBeenCalledWith('close')
        expect(post).toHaveBeenCalledWith('/streaming/city/42?signature=def', {
            preserveState: false,
        })
    })

    it('posts signed reactivation, broadcast and reset URLs from the active broadcast view', () => {
        const post = vi.fn()
        const actionUrls = {
            activateService: { 5: '/activate-service?signature=1' },
            activateBroadcast: { 9: '/activate-broadcast?signature=2' },
            resetService: { 5: '/reset-service?signature=3' },
        }
        const context = {
            service: { id: 5 },
            broadcastId: 9,
            actionUrls,
            $inertia: { post },
        }

        ActiveBroadcast.methods.reactivateService.call(context)
        ActiveBroadcast.methods.reactivateBroadcast.call(context)
        ActiveBroadcast.methods.reset.call(context)

        expect(post).toHaveBeenNthCalledWith(1, '/activate-service?signature=1', {
            preserveState: false,
        })
        expect(post).toHaveBeenNthCalledWith(2, '/activate-broadcast?signature=2', {
            preserveState: false,
        })
        expect(post).toHaveBeenNthCalledWith(3, '/reset-service?signature=3', {
            preserveState: false,
        })
    })
})
