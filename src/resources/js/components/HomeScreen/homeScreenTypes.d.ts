/**
 * Gemeinsame Typen für die Tabs des Startbildschirms.
 *
 * Die Strukturen entsprechen den JSON-Daten, die der HomeController an die
 * Vue-Komponenten übergibt.
 */

/** Kennung, wie sie von den Laravel-Modellen geliefert wird. */
export type HomeScreenId = number | string

/** Benutzer des Startbildschirms. */
export interface HomeScreenUser {
    id: HomeScreenId
    name: string
    isAdmin?: boolean
    isLocalAdmin?: boolean
    [key: string]: unknown
}

/** Konfiguration eines einzelnen Tabs. */
export interface HomeScreenTabConfig {
    ministries?: string[]
    mine?: boolean
    [key: string]: unknown
}

/** Einstellungen des Startbildschirms. */
export interface HomeScreenSettings {
    predicantServicesCities?: HomeScreenId[]
    [key: string]: unknown
}

/** Gemeinde eines Gottesdienstes. */
export interface HomeScreenCity {
    id?: HomeScreenId
    name?: string
    /** Ob ein Google-Zugriffstoken hinterlegt ist, ohne den Wert zu enthalten. */
    hasGoogleToken?: boolean
    youtube_channel_url?: string | null
    [key: string]: unknown
}

/** Gottesdienst in der Übersicht des Startbildschirms. */
export interface HomeScreenService {
    id: HomeScreenId
    slug?: string
    date?: string
    timeText?: string
    locationText?: string
    freeSeatsText?: string
    youtube_url?: string | null
    creatingStream?: boolean
    city_id?: HomeScreenId
    city?: HomeScreenCity
    pastors?: HomeScreenPerson[]
    organists?: HomeScreenPerson[]
    sacristans?: HomeScreenPerson[]
    ministriesByCategory?: Record<string, HomeScreenPerson[]>
    bookings?: unknown[]
    [key: string]: unknown
}

/** Mitwirkende Person eines Gottesdienstes. */
export interface HomeScreenPerson {
    id: HomeScreenId
    name: string
    [key: string]: unknown
}

/** Aktiver Stream eines Gottesdienstes. */
export interface ActiveStream {
    service: HomeScreenService
    [key: string]: unknown
}

/** Streams einer Gemeinde. */
export interface StreamGroup {
    city: string
    streams: ActiveStream[]
    troubleShooter: string
    [key: string]: unknown
}

/** Signierter Link zum Streaming-Troubleshooter einer sichtbaren Gemeinde. */
export interface TroubleshooterLink {
    city: string
    url: string
    [key: string]: unknown
}

/** Urlaubsantrag mit den schaltbaren Statusflächen. */
export interface AbsenceRequest {
    id: HomeScreenId
    reason?: string
    from?: string
    to?: string
    updated_at?: string
    checked_at?: string | null
    checking?: boolean
    approving?: boolean
    user: { name: string; [key: string]: unknown }
    checked_by?: { name: string; [key: string]: unknown } | null
    [key: string]: unknown
}

/** Kasualie in der Übersicht des Startbildschirms. */
export interface HomeScreenRite {
    id: HomeScreenId
    [key: string]: unknown
}

/** Benutzer in der Abwesenheitsübersicht. */
export interface AbsenceOverviewUser extends HomeScreenUser {
    pools: unknown[]
}

/** Abwesenheit in der Übersicht des Startbildschirms. */
export interface HomeScreenAbsence {
    durationText?: string
    reason?: string
    replacementText?: string
    replacement_notes?: string | null
    [key: string]: unknown
}

/** Vertretung für eine Abwesenheit. */
export interface HomeScreenReplacement {
    absence: HomeScreenAbsence & { user: { name: string; [key: string]: unknown } }
    [key: string]: unknown
}

/** Pool, für den der Benutzer Poolmeister ist. */
export interface MasteredPool {
    start: string
    end: string
    pool: { name: string; [key: string]: unknown }
    [key: string]: unknown
}

export {}
