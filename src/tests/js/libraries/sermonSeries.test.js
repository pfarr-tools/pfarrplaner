import { suggestSermonSeries } from '@/libraries/sermonSeries'

/** Prüft den Vorschlag für die Predigtreihe aus Festkreis und Gottesdienstdatum. */
function defineSermonSeriesTests() {
    /** Erzeugt liturgische Angaben mit dem angegebenen Festkreis. */
    function liturgicalInfo(festkreis) {
        return { Festkreis: festkreis }
    }

    /** Advent im November gehört zum Kirchenjahr des Folgejahres. */
    function suggestsAdventOfFollowingYear() {
        expect(suggestSermonSeries(liturgicalInfo('Adventszeit'), '2025-11-29T23:00:00.000Z')).toBe(
            'Advent 2026',
        )
    }

    /** Weihnachtszeit im Dezember ergänzt das Folgejahr zweistellig. */
    function suggestsChristmasWithFollowingYear() {
        expect(
            suggestSermonSeries(liturgicalInfo('Weihnachtszeit'), '2025-12-23T23:00:00.000Z'),
        ).toBe('Weihnachtszeit 2026-27')
    }

    /** Weihnachtszeit im Januar behält das laufende Kirchenjahr. */
    function suggestsChristmasInJanuary() {
        expect(
            suggestSermonSeries(liturgicalInfo('Weihnachtszeit'), '2026-01-02T23:00:00.000Z'),
        ).toBe('Weihnachtszeit 2026-27')
    }

    /** Weitere Festkreise werden mit dem Kalenderjahr übernommen. */
    function suggestsOtherSeasons() {
        expect(
            suggestSermonSeries(liturgicalInfo('Passionszeit'), '2026-03-20T12:00:00.000Z'),
        ).toBe('Passionszeit 2026')
        expect(
            suggestSermonSeries(liturgicalInfo('Trinitatiszeit'), '2026-09-13T12:00:00.000Z'),
        ).toBe('Trinitatiszeit 2026')
    }

    /** Ein leerer Festkreis liefert keinen Vorschlag. */
    function returnsEmptyStringWithoutSeason() {
        expect(suggestSermonSeries(liturgicalInfo(''), '2026-03-20T12:00:00.000Z')).toBe('')
        expect(suggestSermonSeries(null, '2026-03-20T12:00:00.000Z')).toBe('')
    }

    /** Ohne verwertbares Datum liefert der Helper keinen Vorschlag. */
    function returnsEmptyStringWithoutDate() {
        expect(suggestSermonSeries(liturgicalInfo('Adventszeit'), null)).toBe('')
    }

    /** Liturgische Angaben können auch als Liste ankommen. */
    function acceptsListOfLiturgicalInfo() {
        expect(
            suggestSermonSeries([liturgicalInfo('Adventszeit')], '2025-11-29T23:00:00.000Z'),
        ).toBe('Advent 2026')
    }

    it('suggests Advent 2026 for the first Sunday of Advent in 2025', suggestsAdventOfFollowingYear)
    it('suggests Weihnachtszeit 2026-27 in December', suggestsChristmasWithFollowingYear)
    it('suggests Weihnachtszeit 2026-27 in January', suggestsChristmasInJanuary)
    it('suggests other seasons with the calendar year', suggestsOtherSeasons)
    it('returns an empty string without a season', returnsEmptyStringWithoutSeason)
    it('returns an empty string without a valid date', returnsEmptyStringWithoutDate)
    it('accepts a list of liturgical information', acceptsListOfLiturgicalInfo)
}

describe('suggestSermonSeries', defineSermonSeriesTests)
