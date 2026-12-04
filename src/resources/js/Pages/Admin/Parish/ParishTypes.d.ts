/**
 * Typen für die Verwaltung von Pfarrämtern.
 */

/** Ein Pfarramt, wie es vom Backend an den Editor geliefert wird. */
export interface Parish {
    /** Primärschlüssel; fehlt bei einem neuen Pfarramt. */
    id?: number | string
    /** Name des Pfarramts. */
    name?: string
    /** Bezeichnung in DaviP. */
    code?: string
    /** Name der Teilkirchengemeinde. */
    congregation_name?: string
    /** Link zur Teilkirchengemeinde. */
    congregation_url?: string
    /** Straße. */
    address?: string
    /** Postleitzahl. */
    zip?: string
    /** Ort. */
    city?: string
    /** Telefonnummer. */
    phone?: string
    /** E-Mail-Adresse. */
    email?: string
    /** Assistenz im Büro. */
    assistant?: string
    /** Öffnungszeiten. */
    opening_hours?: string
    /** CSV-formatierte Straßeneinträge aus DaviP. */
    csv?: string
    /** Fremdschlüssel der zugehörigen Kirchengemeinde. */
    city_id?: number | string | null
    /** Auswahlwert für die zugehörige Kirchengemeinde. */
    owningCity?: number | string | null
}

/** Eintrag in der Liste der Pfarrämter. */
export interface ParishListItem {
    /** Primärschlüssel. */
    id: number | string
    /** Name des Pfarramts. */
    name?: string
    /** Name der zugehörigen Kirchengemeinde. */
    city?: string | null
    /** Bezeichnung in DaviP. */
    code?: string | null
}
