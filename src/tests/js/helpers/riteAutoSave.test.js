import {
    buildRiteAutosavePayload,
    clearRiteDraft,
    clearRiteStorageOnLogout,
    getRiteDraft,
    isLogoutUrl,
    isRiteAutosaveConflict,
    saveRiteDraft,
    updateRiteBaseTimestamp,
} from '@/helpers/riteAutoSave'
import { beforeEach } from 'vitest'

describe('rite autosave drafts', () => {
    beforeEach(() => window.localStorage.clear())

    it('stores drafts and removes only the snapshot confirmed by the server', () => {
        const first = { id: 4, notes: 'first' }
        const snapshot = saveRiteDraft('funerals', 4, first)

        expect(getRiteDraft('funerals', 4).data).toEqual(first)
        saveRiteDraft('funerals', 4, { id: 4, notes: 'newer' })

        expect(clearRiteDraft('funerals', 4, snapshot)).toBe(false)
        expect(getRiteDraft('funerals', 4).data.notes).toBe('newer')
        expect(clearRiteDraft('funerals', 4, JSON.stringify({ id: 4, notes: 'newer' }))).toBe(true)
        expect(getRiteDraft('funerals', 4)).toBeNull()
    })

    it('removes autosaves and legacy drafts on logout but keeps other settings', () => {
        window.localStorage.setItem(
            'pfarrplaner',
            JSON.stringify({
                autosaves: { funerals: { 4: { data: { id: 4 }, updatedAt: 'now' } } },
                funerals: { 7: { notes: 'legacy draft' } },
                sidebarPinned: true,
            }),
        )
        window.localStorage.setItem('pfarrplaner_sidebar_pinned', 'true')

        clearRiteStorageOnLogout()

        const stored = JSON.parse(window.localStorage.getItem('pfarrplaner'))
        expect(stored.autosaves).toBeUndefined()
        expect(stored.funerals).toBeUndefined()
        expect(stored.sidebarPinned).toBe(true)
        expect(window.localStorage.getItem('pfarrplaner_sidebar_pinned')).toBe('true')
        expect(getRiteDraft('funerals', 4)).toBeNull()
    })

    it('removes the storage key when it only contained drafts', () => {
        saveRiteDraft('baptisms', 8, { notes: 'draft' })

        clearRiteStorageOnLogout()

        expect(window.localStorage.getItem('pfarrplaner')).toBeNull()
    })

    it('removes malformed storage on logout', () => {
        window.localStorage.setItem('pfarrplaner', '{not json')

        clearRiteStorageOnLogout()

        expect(window.localStorage.getItem('pfarrplaner')).toBeNull()
    })

    it('detects logout navigation targets only', () => {
        expect(isLogoutUrl('/logout')).toBe(true)
        expect(isLogoutUrl('https://example.test/logout')).toBe(true)
        expect(isLogoutUrl('https://example.test/app/logout')).toBe(true)
        expect(isLogoutUrl('/')).toBe(false)
        expect(isLogoutUrl('/api/health')).toBe(false)
    })

    it('builds optimistic autosave payloads and detects conflict responses', () => {
        const payload = buildRiteAutosavePayload(
            JSON.stringify({ id: 4, notes: 'neu' }),
            '2026-01-01T10:00:00Z',
        )
        expect(payload).toEqual({
            id: 4,
            notes: 'neu',
            _autosave: true,
            _base_updated_at: '2026-01-01T10:00:00Z',
        })
        expect(buildRiteAutosavePayload(JSON.stringify({ id: 4 }), null)).toEqual({
            id: 4,
            _autosave: true,
        })
        expect(isRiteAutosaveConflict({ response: { status: 409 } })).toBe(true)
        expect(isRiteAutosaveConflict({ response: { status: 422 } })).toBe(false)
        expect(
            updateRiteBaseTimestamp({ data: { updated_at: '2026-01-02T10:00:00Z' } }, null),
        ).toBe('2026-01-02T10:00:00Z')
        expect(updateRiteBaseTimestamp({ data: {} }, 'alt')).toBe('alt')
    })

    it('preserves unrelated browser backups', () => {
        window.localStorage.setItem(
            'pfarrplaner',
            JSON.stringify({ funerals: { 4: { notes: 'backup' } } }),
        )
        const snapshot = saveRiteDraft('baptisms', 8, { notes: 'draft' })
        clearRiteDraft('baptisms', 8, snapshot)

        expect(JSON.parse(window.localStorage.getItem('pfarrplaner')).funerals[4].notes).toBe(
            'backup',
        )
    })
})
