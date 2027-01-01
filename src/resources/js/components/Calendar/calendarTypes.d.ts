/**
 * Gemeinsame Typen für die Kalender-Komponenten.
 *
 * Die Strukturen spiegeln die JSON-Daten wider, die Laravel über Inertia und
 * die Kalender-APIs an die Vue-Komponenten liefert.
 */

import type { Dayjs } from 'dayjs'
import type { AxiosInstance } from 'axios'
import type { Emitter } from 'mitt'

/** Kennung, wie sie von den Laravel-Modellen geliefert wird. */
export type CalendarId = number | string

/** Gemeinde, die im Kalender als Spalte oder Zeile erscheint. */
export interface CalendarCity {
    id: CalendarId
    name: string
    is_org?: boolean
    childIds?: CalendarId[]
    loading?: boolean
    youtube_channel_url?: string | null
    default_ministries?: string[]
    [key: string]: unknown
}

/** Person, die an einem Gottesdienst mitwirkt. */
export interface CalendarPerson {
    id: CalendarId
    name: string
    first_name?: string | null
    last_name?: string | null
    title?: string | null
    email?: string | null
    image?: string | null
    [key: string]: unknown
}

/** Angemeldeter Benutzer mit seinen Kalender-Einstellungen. */
export interface CalendarUser {
    id: CalendarId
    hiddenCities?: Record<string, CalendarCity>
    isPastor?: boolean
    [key: string]: unknown
}

/** Von Inertia geteilteProps des Kalenders. */
export interface CalendarPageProps {
    labels: Record<string, string>
    settings: {
        calendar_name_format?: string
        selfentry_ministries?: string[]
        [key: string]: unknown
    }
    currentUser: { data: CalendarUser }
    [key: string]: unknown
}

/** Abwesenheit, die in einem Tageskopf angezeigt wird. */
export interface CalendarAbsence {
    name: string
    label?: string
    [key: string]: unknown
}

/** Liturgische Angaben zu einem Tag. */
export interface CalendarLiturgy {
    title?: string
    name?: string
    Bezeichnung?: string
    perikope?: unknown
    litColor?: string
    feastCircleName?: string
    'CSS-Farbe'?: string
    [key: string]: unknown
}

/** Auswahlmöglichkeit im Kalenderfilter. */
export interface CalendarOption {
    id: CalendarId
    name: string
    group?: string
    [key: string]: unknown
}

/** Ziel der schnellen Zuordnung von Personen zu einem Gottesdienst. */
export interface CalendarTarget {
    people: CalendarPerson[]
    ministry: string | null
    exclusive?: boolean
}

/** Ort eines Gottesdienstes mit den hinterlegten Standardzeiten. */
export interface CalendarLocation {
    name?: string
    default_time?: string | null
    [key: string]: unknown
}

/** Kasualie (Taufe, Beerdigung oder Trauung) eines Gottesdienstes. */
export interface CalendarRite {
    id?: CalendarId
    type?: string
    candidate_name?: string
    buried_name?: string
    spouse1_name?: string
    spouse1_birth_name?: string
    spouse2_name?: string
    spouse2_birth_name?: string
    [key: string]: unknown
}

/** Gottesdienst in der Darstellung des Kalenders. */
export interface CalendarService {
    id: CalendarId
    slug?: string
    date?: string
    city_id?: CalendarId
    city?: CalendarCity
    time?: string | null
    timeText?: string
    isSpecialTime?: boolean
    isSpecialLocation?: boolean
    location?: CalendarLocation | null
    locationText?: string
    locationTextWithCity?: string
    special_location?: string | null
    descriptionText?: string
    titleText?: string
    internal_remarks?: string | null
    youtube_url?: string | null
    liveDashboardUrl?: string | null
    isEditable?: boolean
    isMine?: boolean
    isAlternateProprium?: boolean
    hidden?: boolean
    canSelfAssign?: boolean
    selfAssignViaPredicantClaim?: boolean
    need_predicant?: boolean | number
    pastors?: CalendarPerson[]
    organists?: CalendarPerson[]
    sacristans?: CalendarPerson[]
    ministriesByCategory?: Record<string, CalendarPerson[]>
    participantText?: Record<string, string>
    baptismCount?: number
    baptisms?: CalendarRite[]
    baptismSummary?: string
    baptismsText?: string
    funeral?: boolean | CalendarRite
    funerals?: CalendarRite[]
    funeralSummary?: string
    weddings?: CalendarRite[]
    cc?: unknown
    cc_lesson?: string
    cc_location?: string
    cc_staff?: string
    controlled_access?: boolean
    liturgicalInfo?: CalendarLiturgy
    [key: string]: unknown
}

/** Tag mit allen Gottesdiensten und liturgischen Daten. */
export interface CalendarDayData {
    id?: CalendarId
    date: string
    liturgy: CalendarLiturgy | CalendarLiturgy[]
    absences?: CalendarAbsence[]
    services?: Record<string, CalendarService[]>
    [key: string]: unknown
}

/** Rohdaten eines Termins aus der Veranstaltungs-API. */
export interface CalendarEventRaw {
    event_slug?: string
    event_id?: CalendarId
    occurence_id?: CalendarId
    isRecurring?: boolean
    [key: string]: unknown
}

/** Individuelle Darstellungsoptionen eines Termins. */
export interface CalendarEventStyle {
    backgroundColor?: string
    borderColor?: string
    color?: string
    [key: string]: unknown
}

/** Termin, wie er von der Veranstaltungs-API geliefert wird. */
export interface CalendarEvent {
    id: CalendarId
    start: string
    end: string
    title: string
    location?: string
    isAllday?: boolean
    isReadOnly?: boolean
    customStyle?: CalendarEventStyle
    segment?: CalendarEventSegment
    raw?: CalendarEventRaw
    [key: string]: unknown
}

/** Auf einen sichtbaren Zeitraum zugeschnittenes Segment eines Termins. */
export interface CalendarEventSegment {
    isMultiDay: boolean
    firstEventDay: Dayjs
    lastEventDay: Dayjs
    isFirstDay: boolean
    isLastDay: boolean
    continuesBefore: boolean
    continuesAfter: boolean
    startColumn?: number
    columnSpan?: number
}

/** Termin mit berechnetem Segment für die Monatsansicht. */
export interface NormalizedCalendarEvent extends CalendarEvent {
    segmentKey: string
    segment: CalendarEventSegment
}

/** Tag in der Monatsübersicht der Veranstaltungen. */
export interface CalendarGridDay {
    key: string
    label: string
    date: Dayjs
    inMonth: boolean
}

/** Woche in der Monatsübersicht der Veranstaltungen. */
export interface CalendarGridWeek {
    key: string
    weekNumber: number
    days: CalendarGridDay[]
}

/** Callback einer Paste-Operation von vuedraggable. */
export interface DraggableChangeEvent {
    added?: { newIndex: number; element: CalendarCity }
    removed?: { oldIndex: number; element: CalendarCity }
    moved?: { oldIndex: number; newIndex: number; element: CalendarCity }
    [key: string]: unknown
}

/** Vom EventBus-Plugin übertragene Ereignisse. */
export interface CalendarBusEvents {
    'selfentry-ministries-changed': string[]
    [key: string]: unknown
}

/** Vom Plugin EventBus bereitgestellter Emitter. */
export type CalendarEventEmitter = Emitter<CalendarBusEvents>

/** Authentifizierter HTTP-Client aus dem PfarrplanerAPI-Mixin. */
export type CalendarApiClient = () => AxiosInstance

declare module 'vue' {
    interface ComponentCustomProperties {
        /** vom LaravelPermission-Plugin installierte Berechtigungsprüfung. */
        hasPermission(permission: string): boolean
        /** vom EventBus-Plugin installierter Emitter. */
        $bus: CalendarEventEmitter
        /** vom PfarrplanerAPI-Mixin bereitgestellter Zustandsschlüssel. */
        $componentState: string
        /** vom PfarrplanerAPI-Mixin bereitgestellte Aktualisierung des Zustandsschlüssels. */
        $updateComponentState(): void
        /** vom PfarrplanerAPI-Mixin bereitgestellte Speicherung einer Nutzer-Einstellung. */
        setUserSetting(key: string, value: unknown): void
    }
}

export {}
