import { describe, expect, it } from 'vitest'
import { getApiErrorMessage, getApiFieldError, getApiValidationErrors } from '@/helpers/apiError'

describe('API error helpers', () => {
    it('liest Laravel-Validierungsfehler und Meldungen aus', () => {
        const error = {
            message: 'Network error',
            response: {
                data: {
                    message: 'Ungültige Eingabe.',
                    errors: {
                        email: ['E-Mail fehlt.', 'E-Mail ungültig.'],
                        name: 'Name fehlt.',
                    },
                },
            },
        }

        expect(getApiValidationErrors(error)).toEqual({
            email: ['E-Mail fehlt.', 'E-Mail ungültig.'],
            name: ['Name fehlt.'],
        })
        expect(getApiFieldError(error, 'email')).toBe('E-Mail fehlt.')
        expect(getApiErrorMessage(error, 'Fallback')).toBe('Ungültige Eingabe.')
    })

    it('fällt auf Fehlermeldung und Fallback zurück', () => {
        expect(getApiErrorMessage({ message: 'Netzwerkfehler' }, 'Fallback')).toBe('Netzwerkfehler')
        expect(getApiErrorMessage(null, 'Fallback')).toBe('Fallback')
        expect(getApiFieldError({}, 'email')).toBe('')
    })
})
