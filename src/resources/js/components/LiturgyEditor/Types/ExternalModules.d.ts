/**
 * Typdeklarationen für die im LiturgyEditor verwendeten Pfarr.tools-Pakete.
 *
 * Die Pakete werden als JavaScript ausgeliefert und enthalten keine eigenen
 * Typdeklarationen.
 */

declare module '@pfarr.tools/romanize' {
    /**
     * Wandelt eine Zahl in ihre römische Schreibweise um.
     *
     * @param value Zahl, die umgewandelt werden soll.
     * @returns Römische Darstellung der Zahl.
     */
    export function romanize(value: number | string): string

    const romanizeDefault: typeof romanize
    export default romanizeDefault
}

declare module '@vueform/multiselect/themes/default.css'

declare module '@pfarr.tools/relative-date' {
    /** Format, in dem die Paketfunktion Datumsangaben erwartet. */
    export const DATE_FORMAT: string

    /**
     * Beschreibt ein Datum relativ zum Referenzdatum auf Deutsch.
     *
     * @param date Datum, das beschrieben werden soll.
     * @param referenceDate Referenzdatum, meist der aktuelle Tag.
     * @returns Menschlich lesbare Beschreibung des Datums.
     */
    export function relativeDate(
        date: string | import('dayjs').Dayjs,
        referenceDate: string | import('dayjs').Dayjs,
    ): string

    const relativeDateDefault: typeof relativeDate
    export default relativeDateDefault
}
