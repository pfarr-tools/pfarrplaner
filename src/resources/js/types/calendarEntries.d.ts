/**
 * Typisierte Datenverträge für die autorisierte Kalendereintrags-API
 * `GET /api/kalender/eintraege`.
 */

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

/** Autorisierte Darstellung eines Kalendereintrags. */
export interface CalendarEntryPresentation {
    id: number
    uuid: string
    type: string
    title: string
    description: string
    location: string
    starts_at: string
    ends_at: string
    all_day: boolean
    timezone: string
    status: string
    busy: boolean
    visibility: string
    categories: string[]
    metadata?: Record<string, unknown>
    participants?: Array<{ id: number | string; role: string }>
    city_ids?: Array<number | string>
    location_ids?: Array<number | string>
    tag_ids?: Array<number | string>
}

/** Antwortumschlag des Kalender-Endpunkts. */
export interface CalendarEntriesResponse {
    data: CalendarEntryPresentation[]
}
