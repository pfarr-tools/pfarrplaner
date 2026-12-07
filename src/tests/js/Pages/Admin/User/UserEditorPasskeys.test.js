import { beforeEach, describe, expect, it, vi } from 'vitest'

const { router } = vi.hoisted(() => ({
    router: { patch: vi.fn(), delete: vi.fn() },
}))

vi.mock('@inertiajs/vue3', () => ({ router }))

import UserEditor from '@/Pages/Admin/User/UserEditor.vue'

describe('UserEditor passkey management', () => {
    beforeEach(() => {
        vi.clearAllMocks()
        window.prompt = vi.fn()
        window.route.mockImplementation((name, params) => `/${name}/${params.join('/')}`)
    })

    it('renames the selected passkey after trimming the prompted name', () => {
        window.prompt.mockReturnValue('  Neuer Name  ')

        UserEditor.methods.renamePasskey.call({ myUser: { id: 42 } }, { id: 7, name: 'Alter Name' })

        expect(router.patch).toHaveBeenCalledWith('/user.passkeys.rename-target/42/7', {
            name: 'Neuer Name',
        })
    })

    it('does not submit an empty or unchanged passkey name', () => {
        window.prompt.mockReturnValue('   ')
        UserEditor.methods.renamePasskey.call({ myUser: { id: 42 } }, { id: 7, name: 'Passkey' })

        window.prompt.mockReturnValue('Passkey')
        UserEditor.methods.renamePasskey.call({ myUser: { id: 42 } }, { id: 7, name: 'Passkey' })

        expect(router.patch).not.toHaveBeenCalled()
    })

    it('confirms before revoking one passkey', () => {
        window.confirm.mockReturnValueOnce(false)
        UserEditor.methods.revokePasskey.call({ myUser: { id: 42 } }, { id: 7, name: 'Passkey' })
        expect(router.delete).not.toHaveBeenCalled()

        window.confirm.mockReturnValueOnce(true)
        UserEditor.methods.revokePasskey.call({ myUser: { id: 42 } }, { id: 7, name: 'Passkey' })
        expect(router.delete).toHaveBeenCalledWith('/user.passkeys.destroy-target/42/7')
    })
})
