import { describe, expect, it } from 'vitest'
import { sanitizeHtml } from '@/libraries/sanitizeHtml.js'

describe('sanitizeHtml', () => {
    it('entfernt Skripte aus Rich-Text-HTML', () => {
        const resultat = sanitizeHtml('<p>Hallo</p><script>alert("x")</script>')

        expect(resultat).toContain('<p>Hallo</p>')
        expect(resultat).not.toContain('<script')
        expect(resultat).not.toContain('alert')
    })

    it('entfernt Event-Handler-Attribute', () => {
        const resultat = sanitizeHtml('<span onclick="alert(1)">Text</span>')

        expect(resultat).toContain('Text')
        expect(resultat).not.toContain('onclick')
    })

    it('entfernt javascript:-URLs', () => {
        const resultat = sanitizeHtml('<a href="javascript:alert(1)">Link</a>')

        expect(resultat).not.toContain('javascript:')
    })

    it('behält erlaubte Formatierung bei', () => {
        const resultat = sanitizeHtml('<p><strong>Wichtig</strong></p>')

        expect(resultat).toContain('<strong>Wichtig</strong>')
    })

    it('behandelt fehlende Werte als leeren Text', () => {
        expect(sanitizeHtml(null)).toBe('')
        expect(sanitizeHtml(undefined)).toBe('')
    })
})
