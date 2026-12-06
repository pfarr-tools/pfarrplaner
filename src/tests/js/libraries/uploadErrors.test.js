import { describe, expect, it } from 'vitest'
import { describeUploadError } from '@/libraries/uploadErrors'

/** Prüft die verständliche Darstellung von Upload-Fehlern. */
describe('describeUploadError', () => {
    /** Servermeldungen werden unverändert übernommen. */
    it('prefers the server message', () => {
        const error = { response: { status: 422, data: { message: 'Dateiendung nicht erlaubt.' } } }

        expect(describeUploadError(error)).toBe('Dateiendung nicht erlaubt.')
    })

    /** Ein abgebrochener Transport wird als Verbindungsproblem erklärt. */
    it('translates a network error', () => {
        const error = { code: 'ERR_NETWORK', message: 'Network Error' }

        expect(describeUploadError(error)).toBe(
            'Die Verbindung zum Server wurde unterbrochen. Bitte prüfen Sie die Verbindung und versuchen Sie es erneut.',
        )
    })

    /** Zeitüberschreitungen erhalten denselben verständlichen Hinweis. */
    it('translates a timeout', () => {
        expect(describeUploadError({ message: 'timeout of 0ms exceeded' })).toContain(
            'Verbindung zum Server wurde unterbrochen',
        )
    })

    /** Zu große Dateien und abgelaufene Sitzungen erhalten konkrete Hinweise. */
    it('explains common HTTP errors', () => {
        expect(describeUploadError({ response: { status: 413 } })).toBe(
            'Die Datei ist zu groß. Bitte wählen Sie eine kleinere Datei.',
        )
        expect(describeUploadError({ response: { status: 419 } })).toBe(
            'Die Sitzung ist abgelaufen. Bitte laden Sie die Seite neu und versuchen Sie es erneut.',
        )
        expect(describeUploadError({ response: { status: 422 } })).toBe(
            'Die Datei konnte nicht geprüft werden. Bitte prüfen Sie Dateiname und Dateityp.',
        )
    })

    /** Ohne Angaben bleibt eine allgemeine deutsche Meldung. */
    it('falls back to a generic message', () => {
        expect(describeUploadError(null)).toBe(
            'Der Upload ist fehlgeschlagen. Bitte versuchen Sie es erneut.',
        )
    })
})
