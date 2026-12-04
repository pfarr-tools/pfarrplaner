/**
 * Typen für die Verwaltung liturgischer Texte.
 */

/** Auswahloption eines Selectize-Feldes. */
export interface SelectOption {
    /** Wert der Option. */
    id: string
    /** Anzeigetext der Option. */
    name: string
}

/** Ein liturgischer Text, wie er vom Backend an den Editor geliefert wird. */
export interface LiturgicalText {
    /** Primärschlüssel; fehlt bei einem neuen Text. */
    id?: number | string
    /** Titel des Textes. */
    title?: string
    /** HTML-Inhalt des Textes. */
    text?: string
    /** Quellenangaben. */
    source?: string
    /** Interne Anmerkungen. */
    notice?: string
    /** Code für den Ablaufplan. */
    agenda_code?: string | null
    /** Codes der ersetzten Variablen. */
    needs_replacement?: string | null
}
