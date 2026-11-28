/**
 * Typdeklarationen für die im Startbildschirm verwendeten Pakete ohne eigene
 * Typdefinitionen.
 */

declare module 'vue-dataset' {
    import type { DefineComponent } from 'vue'

    /** Tabellenkomponente des Dataset-Pakets. */
    export const Dataset: DefineComponent<Record<string, unknown>>

    /** Zeilenkomponente des Dataset-Pakets. */
    export const DatasetItem: DefineComponent<Record<string, unknown>>

    /** Suchfeld des Dataset-Pakets. */
    export const DatasetSearch: DefineComponent<Record<string, unknown>>
}
