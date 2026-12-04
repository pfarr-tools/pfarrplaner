import { describe, expect, it } from 'vitest'
import ItemTextStats from '@/components/LiturgyEditor/Elements/ItemTextStats.vue'

/**
 * Erzeugt einen Testkontext für die statistischen Methoden.
 *
 * @param {object} item Liturgieelement.
 * @param {object} [service] Zugehöriger Gottesdienst.
 * @returns {object} Testkontext.
 */
function context(item, service = {}) {
    return {
        item,
        service,
        wpm: 120,
        getItemText: ItemTextStats.methods.getItemText,
        getItemWPM: ItemTextStats.methods.getItemWPM,
        getVersesToDisplay: ItemTextStats.methods.getVersesToDisplay,
        quotableSongText: ItemTextStats.methods.quotableSongText,
    }
}

describe('ItemTextStats', () => {
    it('normalisiert Freitext-HTML', () => {
        const ctx = context({
            data_type: 'freetext',
            title: 'Text',
            data: { description: '<p>Erster</p><br>Zweiter</br>' },
        })

        expect(ctx.getItemText()).toContain('Erster')
    })

    it('liest Psalm-, Predigt- und Lesetexte', () => {
        expect(
            context({
                data_type: 'psalm',
                data: { psalm: { text: ' Psalmtext ' } },
            }).getItemText(),
        ).toBe(' Psalmtext ')
        expect(
            context(
                { data_type: 'sermon', data: {} },
                { sermon: { text: 'Predigt' } },
            ).getItemText(),
        ).toBe('Predigt')
        expect(
            context({
                data_type: 'reading',
                data: { fullText: 'Lesung' },
            }).getItemText(),
        ).toBe('Lesung')
    })

    it('behandelt Lieder ohne Lieddetail und unbekannte Typen', () => {
        expect(context({ data_type: 'song', data: {} }).getItemText()).toBe('')
        expect(context({ data_type: 'unknown', data: {} }).getItemText()).toBe('')
    })

    it('fällt bei Lesetexten auf customText und text zurück', () => {
        expect(
            context({ data_type: 'reading', data: { customText: 'Eigener Text' } }).getItemText(),
        ).toBe('Eigener Text')
        expect(context({ data_type: 'reading', data: { text: 'Allgemein' } }).getItemText()).toBe(
            'Allgemein',
        )
    })

    it('lässt die Lesegeschwindigkeit pro Element überschreiben', () => {
        const ctx = context({ data_type: 'song', data: { wpm: 70 } })
        expect(ctx.getItemWPM()).toBe(70)
    })

    it('ermittelt die zu singenden Strophen Bereiche', () => {
        const ctx = context({ data_type: 'song', data: {} })
        const song = {
            data: {
                verses: '1-3+5',
                song: {
                    song: { verses: [{ number: 1 }, { number: 2 }, { number: 3 }, { number: 5 }] },
                },
            },
        }

        expect(ctx.getVersesToDisplay(song)).toEqual(['1', '2', '3', '5'])
    })

    it('verwendet die passende Lesegeschwindigkeit', () => {
        expect(context({ data_type: 'song', data: {} }).getItemWPM()).toBe(40)
        expect(context({ data_type: 'psalm', data: {} }).getItemWPM()).toBe(90)
        expect(
            context({ data_type: 'freetext', title: 'Ehr sei dem Vater', data: {} }).getItemWPM(),
        ).toBe(40)
        expect(context({ data_type: 'freetext', title: 'Andere', data: {} }).getItemWPM()).toBe(120)
    })
})
