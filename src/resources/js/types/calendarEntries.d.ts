/**
 * Typisierte Datenverträge für die autorisierte Kalendereintrags-API
 * `GET /api/kalender/eintraege`.
 */

export type {
    CalendarEntriesResponse,
    CalendarEntryPresentation,
} from './openapi.generated'

/** Filterparameter für eine Kalenderbereichsabfrage. */
export interface CalendarEntryQuery {
    /** ISO-Zeitpunkt des inklusiven Beginns. */
    from: string
    /** ISO-Zeitpunkt des exklusiven Endes. */
    to: string
    /** Optionale fachliche Eintragstypen. */
    types?: string[]
    /** Optionale Quellaliasse. */
    sourceTypes?: string[]
    /** Optionale Gemeinde-/Organisationsfilter. */
    cityIds?: Array<number | string>
    /** Optionale stabile Organisationsfilter. */
    organizationIds?: Array<number | string>
    /** Optionale Personenfilter. */
    userIds?: Array<number | string>
    /** Optionale Tagfilter. */
    tagIds?: Array<number | string>
    /** Optionaler Belegt-Status. */
    busy?: boolean
}
