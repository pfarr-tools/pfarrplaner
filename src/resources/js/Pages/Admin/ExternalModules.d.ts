/**
 * Typdeklarationen für externe Module der Verwaltungsseiten.
 *
 * Die Pakete werden als JavaScript ausgeliefert und enthalten keine eigenen
 * Typdeklarationen. Die Deklarationen beschreiben nur die API, die in
 * den Admin-Seiten tatsächlich genutzt wird.
 */

declare module 'vue-dataset' {
    import type { DefineComponent } from 'vue'

    /**
     * Tabellenkomponente mit Filter, Sortierung und Paginierung.
     */
    export const Dataset: DefineComponent

    /** Zeilen-Slot der Dataset-Tabelle. */
    export const DatasetItem: DefineComponent

    /** Suchfeld der Dataset-Tabelle. */
    export const DatasetSearch: DefineComponent

    /** Anzeige der gefilterten Zeilenanzahl. */
    export const DatasetInfo: DefineComponent

    /** Paginierung der Dataset-Tabelle. */
    export const DatasetPager: DefineComponent

    /** Auswahl der Anzahl angezeigter Zeilen. */
    export const DatasetShow: DefineComponent
}

declare module 'css-color-converter' {
    /** Ergebnis einer Farbkonvertierung. */
    export interface CssColor {
        /** Gibt die Farbe als sechsstelligen Hex-Wert zurück. */
        toHexString(): string
        /** Gibt die Farbe als rgba()-Wert zurück. */
        toRgbaString(): string
        /** Gibt die Farbe als rgb()-Wert zurück. */
        toRgbString(): string
        /** Gibt die Farbe als hsl()-Wert zurück. */
        toHslString(): string
    }

    /**
     * Parst eine CSS-Farbangabe.
     *
     * @param value Farbangabe, z. B. `#ff0000` oder `rgb(255, 0, 0)`.
     * @returns Konvertierbare Farbe.
     */
    export function fromString(value: string): CssColor

    /**
     * Erzeugt eine Farbe aus RGB-Komponenten.
     *
     * @param red Rotanteil (0–255).
     * @param green Grünanteil (0–255).
     * @param blue Blauanteil (0–255).
     * @returns Konvertierbare Farbe.
     */
    export function fromRgb(red: number, green: number, blue: number): CssColor

    /**
     * Erzeugt eine Farbe aus RGBA-Komponenten.
     *
     * @param red Rotanteil (0–255).
     * @param green Grünanteil (0–255).
     * @param blue Blauanteil (0–255).
     * @param alpha Alphawert (0–1).
     * @returns Konvertierbare Farbe.
     */
    export function fromRgba(red: number, green: number, blue: number, alpha: number): CssColor
}

declare module 'vue-json-pretty/lib/styles.css'
