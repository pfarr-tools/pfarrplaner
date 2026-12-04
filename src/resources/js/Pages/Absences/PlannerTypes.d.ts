/**
 * Typen für den Abwesenheitsplaner.
 */

import type { DateTime } from 'luxon'

/** Datumswert, wie er vom Planer und vom Backend geliefert wird. */
export type PlannerDate = string | Date | DateTime | null

/** Zeitraum mit Anfang und Ende. */
export type PlannerRange = Array<Date | string | DateTime>

/** Pool, dem eine Pfarrerin oder ein Pfarrer zugeordnet sein kann. */
export interface PlannerPool {
    /** Primärschlüssel. */
    id: number | string
    /** Name des Pools. */
    name: string
    /** Ob der Pool als eigene Planer-Spalte gruppiert wird. */
    groupable?: boolean
}

/** Abwesenheitseintrag aus der Planer-API. */
export interface PlannerAbsence {
    /** Primärschlüssel. */
    id?: number | string
    /** Ob der aktuelle Benutzer den Eintrag bearbeiten darf. */
    canEdit?: boolean
    /** Kennzeichnet einen Poolmaster-Eintrag. */
    poolmaster?: boolean
    /** Zugehöriger Poolmaster-Eintrag. */
    poolmaster_id?: number | string | null
    /** Kennzeichnet eine Vertretung. */
    replacing?: boolean
    /** Kennzeichnet Krankheitstage. */
    sick_days?: boolean
    /** Freigabestatus. */
    workflow_status?: number | string | null
    /** Grund der Abwesenheit. */
    reason?: string
    /** Beginn der Abwesenheit. */
    from?: PlannerDate
    /** Ende der Abwesenheit. */
    to?: PlannerDate
    /** Betroffene Person. */
    user?: { name?: string }
    /** Beschreibung der Vertretung. */
    replacementText?: string
}

/** Tageseintrag einer Person im Planer. */
export interface PlannerUserDay {
    /** Tagesnummer im dargestellten Monat. */
    day: number | string
    /** Datum des Tages. */
    date?: PlannerDate
    /** Anzahl der abgedeckten Tage. */
    duration?: number | string | null
    /** Ob ein Gottesdienst an diesem Tag eingetragen ist. */
    busy?: boolean
    /** Ob die Zelle angezeigt wird. */
    show?: boolean
    /** Zugehörige Abwesenheit. */
    absence?: PlannerAbsence | null
}

/** Person im Abwesenheitsplaner. */
export interface PlannerUser {
    /** Primärschlüssel. */
    id: number | string
    /** Anzeigename. */
    name?: string
    /** Vorname. */
    first_name?: string
    /** Nachname. */
    last_name?: string
    /** Sortierschlüssel. */
    sortName?: string
    /** Ob die Person Pfarrerin oder Pfarrer ist. */
    isPastor?: boolean
    /** Ob die Person in der Ansicht angeheftet ist. */
    pinned?: boolean
    /** Ob Abwesenheiten dieser Person bearbeitet werden dürfen. */
    canEdit?: boolean
    /** Ob Abwesenheiten mit Gottesdiensten angezeigt werden. */
    show_absences_with_services?: boolean
    /** Pools der Person. */
    pools?: PlannerPool[]
}

/** Kalendertag in der Kopfzeile des Planers. */
export interface PlannerDay {
    /** Tagesnummer im dargestellten Monat. */
    day: number | string
    /** Datum des Tages. */
    date: PlannerDate
    /** Feiertagskennzeichnung. */
    holiday?: boolean
}

/** Personen, gruppiert nach Planer-Abschnitt. */
export type PlannerSectionUsers = Record<string, PlannerUser[]>

/** Tagesdaten je Person und Tagesnummer. */
export type PlannerUserDays = Record<string | number, Record<string | number, PlannerUserDay>>

/** Offenzustands der Planer-Abschnitte. */
export type PlannerOpenSections = Record<string, boolean>

/** Zwischengespeicherte Zeiträume je Person. */
export type PlannerDrafts = Record<string | number, PlannerRange>

/** Gewählte Poolkennung je Person. */
export type PlannerSelectedPools = Record<string | number, number | string>
