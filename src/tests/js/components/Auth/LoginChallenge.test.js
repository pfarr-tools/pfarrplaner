import { mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import { describe, expect, it } from 'vitest'
import LoginChallenge from '@/Pages/Auth/LoginChallenge.vue'

describe('LoginChallenge', () => {
    it('focuses the active challenge field and follows method switches', async () => {
        const wrapper = mount(LoginChallenge, { attachTo: document.body })
        await nextTick()

        expect(document.activeElement).toBe(
            wrapper.find('[data-testid="login-totp-digit-0"]').element,
        )

        await wrapper
            .findAll('button')
            .find((button) => button.text().includes('Recovery-Code'))
            .trigger('click')
        await nextTick()
        expect(document.activeElement).toBe(wrapper.find('#recovery-code').element)

        await wrapper
            .findAll('button')
            .find((button) => button.text().includes('Authenticator-App'))
            .trigger('click')
        await nextTick()
        expect(document.activeElement).toBe(
            wrapper.find('[data-testid="login-totp-digit-0"]').element,
        )
        wrapper.unmount()
    })

    it('submits a complete TOTP as soon as the sixth digit is entered', async () => {
        const wrapper = mount(LoginChallenge)
        await wrapper.find('[data-testid="login-totp-digit-0"]').setValue('123456')

        expect(wrapper.vm.$inertia.post).toHaveBeenCalledOnce()
        expect(wrapper.vm.$inertia.post).toHaveBeenCalledWith(
            '/login.challenge.verify',
            { code: '123456' },
            expect.objectContaining({ preserveState: true }),
        )
    })

    it('keeps recovery-code submission manual', async () => {
        const wrapper = mount(LoginChallenge)
        await wrapper
            .findAll('button')
            .find((button) => button.text().includes('Recovery-Code'))
            .trigger('click')
        await wrapper.find('#recovery-code').setValue('recovery-code')

        expect(wrapper.vm.$inertia.post).not.toHaveBeenCalled()

        await wrapper.find('form').trigger('submit')
        expect(wrapper.vm.$inertia.post).toHaveBeenCalledOnce()
    })

    it('submits the entered one-time code to the verification route', async () => {
        const wrapper = mount(LoginChallenge)
        await wrapper.find('[data-testid="login-totp-digit-0"]').setValue('123456')
        await wrapper.find('form').trigger('submit')

        expect(wrapper.vm.$inertia.post).toHaveBeenCalledWith(
            '/login.challenge.verify',
            { code: '123456' },
            expect.objectContaining({ preserveState: true }),
        )
    })

    it('offers a recovery code text field as an alternative', async () => {
        const wrapper = mount(LoginChallenge)
        await wrapper
            .findAll('button')
            .find((button) => button.text().includes('Recovery-Code'))
            .trigger('click')

        expect(wrapper.find('#recovery-code').exists()).toBe(true)
        expect(wrapper.find('[data-testid="login-totp-digit-0"]').exists()).toBe(false)
    })

    it('offers cancellation without an email-code fallback', () => {
        const wrapper = mount(LoginChallenge)
        const cancelButton = wrapper
            .findAll('button')
            .find((button) => button.text().includes('Anmeldung abbrechen'))

        expect(wrapper.text()).not.toContain('E-Mail')
        expect(cancelButton.exists()).toBe(true)
    })

    it('distributes a pasted six-digit code across the TOTP fields', async () => {
        const wrapper = mount(LoginChallenge)
        await wrapper.find('[data-testid="login-totp-digit-0"]').trigger('paste', {
            clipboardData: {
                /**
                 * Liefert den eingefügten Einmalcode für den Test.
                 */
                getData: () => '12-34 56',
            },
        })

        expect(wrapper.vm.code).toBe('123456')
        expect(
            wrapper
                .findAll('[data-testid^="login-totp-digit-"]')
                .map((input) => input.element.value),
        ).toEqual(['1', '2', '3', '4', '5', '6'])
    })
})
