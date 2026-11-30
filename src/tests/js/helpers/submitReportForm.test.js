import { describe, expect, it, vi } from 'vitest'
import dayjs from 'dayjs'
import { submitReportForm } from '@/helpers/submitReportForm.js'

/**
 * Führt den Submit aus und gibt das erzeugte Formular zurück.
 *
 * @param {Record<string, unknown>} [data] Zu serialisierende Werte.
 * @returns {HTMLFormElement} Das erzeugte Formular.
 */
function submit(data) {
    const submitSpy = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {})
    const appendSpy = vi.spyOn(document.body, 'appendChild')
    submitReportForm('/report/render', data)

    const form = /** @type {HTMLFormElement} */ (appendSpy.mock.calls[0][0])
    submitSpy.mockRestore()
    appendSpy.mockRestore()

    return form
}

describe('submitReportForm', () => {
    it('sendet CSRF-Token und geschachtelte Werte als Hidden-Inputs', () => {
        document.head.innerHTML = '<meta name="csrf-token" content="token-123">'
        const form = submit({
            title: 'Gottesdienst',
            flags: { cc: true, count: 3 },
            cities: [1, null, undefined],
            ignored: null,
        })

        expect(form.method).toBe('post')
        expect(form.action).toContain('/report/render')
        const values = /** @type {NodeListOf<HTMLInputElement>} */ (form.querySelectorAll('input'))
        const entries = Array.from(values).map((input) => [input.name, input.value])
        expect(entries).toContainEqual(['_token', 'token-123'])
        expect(entries).toContainEqual(['title', 'Gottesdienst'])
        expect(entries).toContainEqual(['flags[cc]', '1'])
        expect(entries).toContainEqual(['flags[count]', '3'])
        expect(entries).toContainEqual(['cities[]', '1'])
        expect(entries.some(([name]) => name === 'ignored')).toBe(false)
        form.remove()
    })

    it('erzeugt auch ohne Daten ein Formular', () => {
        document.head.innerHTML = ''
        const form = submit({})
        expect(form.querySelectorAll('input')).toHaveLength(0)
        form.remove()
    })

    it('normalisiert Datumswerte und boolecheFalse-Werte', () => {
        document.head.innerHTML = ''
        const date = new Date('2026-11-30T00:00:00.000Z')
        const form = submit({
            date,
            dayjs: dayjs('2026-11-30'),
            off: false,
        })

        const values = /** @type {NodeListOf<HTMLInputElement>} */ (form.querySelectorAll('input'))
        const entries = Array.from(values).map((input) => [input.name, input.value])
        expect(entries).toContainEqual(['date', date.toISOString()])
        expect(entries).toContainEqual(['off', '0'])
        expect(entries.some(([name]) => name === 'dayjs')).toBe(true)
        form.remove()
    })
})
