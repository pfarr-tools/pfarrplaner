/**
 * Ambiente Deklarationen für die legacy-abhängigen Dataset-Komponenten, die
 * von den Eingabe- und Report-Seiten verwendet werden.
 */

declare module 'vue-dataset' {
    import type { DefineComponent } from 'vue'

    /** Zustand, den die Dataset-Komponente über ihren Standard-Slot bereitstellt. */
    export interface DatasetSlotState {
        /** Anzahl der angezeigten Zeilen pro Seite. */
        dsShowEntries: number
        /** Gesamtzahl der gefilterten Zeilen. */
        dsResultsNumber: number
        /** Aktuelle Seite. */
        dsPage: number
        /** Gesamtzahl der Seiten. */
        dsPagecount: number
        /** Index der ersten Zeile auf der aktuellen Seite. */
        dsFrom: number
        /** Index der letzten Zeile auf der aktuellen Seite. */
        dsTo: number
        /** Gefilterte Zeilen. */
        dsData: unknown[]
        /** Indizes der Zeilen auf der aktuellen Seite. */
        dsRows: number[]
        /** Verfügbare Seiten. */
        dsPages: number[]
    }

    /** Tabellenansicht mit Filtern, Sortierung und Seitenumbruch. */
    export const Dataset: DefineComponent<{
        /** Darzustellende Zeilen. */
        dsData?: unknown[]
        /** Felder, nach denen gefiltert wird. */
        dsFilterFields?: Record<string, unknown>
        /** Sortierfelder. */
        dsSortby?: string | string[]
        /** Felder, in denen gesucht wird. */
        dsSearchIn?: string[]
        /** Zuordnung der Suchfelder. */
        dsSearchAs?: Record<string, unknown>
        /** Zuordnung der Sortierfelder. */
        dsSortAs?: Record<string, unknown>
    }>

    /** Zeilen-Wrapper der Dataset-Komponente. */
    export const DatasetItem: DefineComponent<{
        /** HTML-Tag des Wrappers. */
        tag?: string
    }>

    /** Suchfeld der Dataset-Komponente. */
    export const DatasetSearch: DefineComponent<Record<string, unknown>>
    /** Anzeige der Ergebnisanzahl. */
    export const DatasetInfo: DefineComponent<Record<string, unknown>>
    /** Seitenumbruch der Dataset-Komponente. */
    export const DatasetPager: DefineComponent<Record<string, unknown>>
    /** Auswahl der Zeilen pro Seite. */
    export const DatasetShow: DefineComponent<Record<string, unknown>>
}
