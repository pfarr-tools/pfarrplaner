import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
    approveAbsenceWorkflow,
    checkAbsenceWorkflow,
    deleteAbsenceWorkflow,
    fetchAbsencePoolmasters,
} from '@/helpers/absenceApi'

describe('absence API client', () => {
    beforeEach(() => {
        globalThis.route = vi.fn((name, params) => `${name}:${params?.absence ?? ''}`)
    })

    afterEach(() => {
        delete globalThis.route
    })

    it('lädt Poolmaster im Abwesenheitszeitraum', async () => {
        const get = vi.fn().mockResolvedValue({ data: { poolmasters: [{ id: 1, pool_id: 2 }] } })
        const api = vi.fn(() => ({ get }))

        await expect(fetchAbsencePoolmasters(api, 7, '2026-06-01', '2026-06-30')).resolves.toEqual([
            { id: 1, pool_id: 2 },
        ])
        expect(get).toHaveBeenCalledWith('api.absences.poolmasters.period:7', {
            params: { from: '2026-06-01', to: '2026-06-30' },
        })
    })

    it('führt Workflow-Aktionen und Löschung aus', async () => {
        const post = vi
            .fn()
            .mockResolvedValueOnce({ data: { id: 7, workflow_status: 1 } })
            .mockResolvedValueOnce({ data: { id: 7, workflow_status: 2 } })
        const del = vi.fn().mockResolvedValue({ data: [] })
        const api = vi.fn(() => ({ post, delete: del }))

        await expect(checkAbsenceWorkflow(api, 7)).resolves.toEqual({
            id: 7,
            workflow_status: 1,
        })
        await expect(approveAbsenceWorkflow(api, 7)).resolves.toEqual({
            id: 7,
            workflow_status: 2,
        })
        await deleteAbsenceWorkflow(api, 7)
        expect(post).toHaveBeenNthCalledWith(1, 'api.absence.set-checked:7')
        expect(post).toHaveBeenNthCalledWith(2, 'api.absence.set-approved:7')
        expect(del).toHaveBeenCalledWith('api.absence.destroy:7')
    })
})
