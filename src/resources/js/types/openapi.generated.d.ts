// Diese Datei wurde von scripts/generate-openapi-types.mjs aus public/openapi.json erzeugt.
// Nicht manuell bearbeiten; stattdessen OpenAPI-Attribute und public/openapi.json aktualisieren.

/** Poolmaster-Eintrag im Zeitraum einer Abwesenheit. */
export interface AbsencePoolmasterPeriodRecord {
    id: number
    pool_id: number
    user_id: number
    name?: string | null
    /** Kalendertag im Format YYYY-MM-DD (Europe/Berlin). */
    start: string
    /** Kalendertag im Format YYYY-MM-DD (Europe/Berlin). */
    end: string
}

/** Poolmaster-Einträge im Zeitraum einer Abwesenheit. */
export interface AbsencePoolmasterPeriodResponse {
    poolmasters: Array<AbsencePoolmasterPeriodRecord>
}

/** Abwesenheitsdatensatz der Workflow-API. */
export interface AbsenceWorkflowRecord {
    id: number
    user_id: number
    /** ISO-8601-Zeitpunkt in UTC. */
    from: string
    /** ISO-8601-Zeitpunkt in UTC. */
    to: string
    reason?: string | null
    workflow_status: number
    admin_notes?: string | null
    approver_notes?: string | null
    internal_notes?: string | null
    [key: string]: unknown
}

/** Verfügbarkeit einer Person in den Tagesfenstern. */
export interface AvailabilityTimeWindows {
    morning: boolean
    local_standard: boolean
    afternoon: boolean
}

/** Antwortumschlag des Kalender-Endpunkts. */
export interface CalendarEntriesResponse {
    data: Array<CalendarEntryPresentation>
}

/** Beteiligte Person eines Kalendereintrags. */
export interface CalendarEntryParticipant {
    id: number
    role: string
}

/** Autorisierte Darstellung eines Kalendereintrags. */
export interface CalendarEntryPresentation {
    /** Primärschlüssel. */
    id: number
    uuid: string
    type: string
    title: string
    description: string
    location: string
    /** ISO-8601-Zeitpunkt in UTC. */
    starts_at: string
    /** ISO-8601-Zeitpunkt in UTC. */
    ends_at: string
    all_day: boolean
    timezone: string
    status: string
    busy: boolean
    visibility: string
    categories: Array<string>
    metadata?: Record<string, unknown>
    participants?: Array<CalendarEntryParticipant>
    city_ids?: Array<number>
    location_ids?: Array<number>
    tag_ids?: Array<number>
}

/** Verfügbarkeitstag nach Dienstende. */
export interface FuneralAfterDutyDay {
    /** Kalendertag im Format YYYY-MM-DD (Europe/Berlin). */
    date: string
    morning: boolean
    local_standard: boolean
    afternoon: boolean
    reasons: Array<'absence' | 'existing_service' | 'manual_unavailability'>
}

/** Kalenderübersicht nach Dienstende. */
export interface FuneralAfterDutyResponse {
    days: Array<FuneralAfterDutyDay>
    direct_contact_required: boolean
}

/** Verfügbarkeit der Poolmitglieder an einem Tag. */
export interface FuneralAvailabilityMembersResponse {
    /** Kalendertag im Format YYYY-MM-DD (Europe/Berlin). */
    date: string
    users: Array<FuneralAvailabilityUser>
}

/** Aktive Poolmaster-Dienste einer Gemeinde. */
export interface FuneralAvailabilityPoolsResponse {
    pools: Array<FuneralPoolmasterAssignment>
}

/** Verfügbarkeit einer Poolperson an einem Tag. */
export interface FuneralAvailabilityUser {
    id: number
    name: string
    phone: string | null
    email: string | null
    status: 'available' | 'limited' | 'unavailable'
    available: boolean
    reasons: Array<'absence' | 'existing_service' | 'manual_unavailability'>
    time_windows: AvailabilityTimeWindows
}

/** Anwesenheitsstatus und Kontaktdaten der zuständigen Person. */
export interface FuneralPastorContextResponse {
    absent: boolean
    /** Kalendertag im Format YYYY-MM-DD (Europe/Berlin). */
    absence_end: string | null
    pastor: PoolUserSummary
}

/** Pool mit Mitgliedern für die Beerdigungsplanung. */
export interface FuneralPoolSummary {
    id: number
    name: string
    users: Array<PoolUserSummary>
}

/** Aktiver Poolmaster-Dienst. */
export interface FuneralPoolmasterAssignment {
    id: number
    /** Kalendertag im Format YYYY-MM-DD (Europe/Berlin). */
    start: string
    /** Kalendertag im Format YYYY-MM-DD (Europe/Berlin). */
    end: string
    pool: FuneralPoolSummary
}

/** Eintragszahl eines Startbildschirm-Reiters. */
export interface HomeScreenTabCountResponse {
    key: string
    count: number
}

/** Daten eines Startbildschirm-Reiters. */
export interface HomeScreenTabData {
    key: string
    filled?: boolean
    count?: number
    config?: Record<string, unknown>
    services?: Array<Record<string, unknown>>
    absences?: Array<Record<string, unknown>>
    requests?: Array<Record<string, unknown>>
    title?: string
    icon?: string
    [key: string]: unknown
}

/** Antwort eines Startbildschirm-Reiters. */
export interface HomeScreenTabResponse {
    data: HomeScreenTabData
}

/** Schlanke Personendarstellung für Auswahllisten. */
export interface ListedPerson {
    id: number
    title?: string | null
    first_name: string | null
    last_name: string | null
    name: string
    email?: string | null
    image?: string | null
    fullNameText?: string
    isOfficialUser?: boolean
    [key: string]: unknown
}

/** Dienstkategorie für die Gottesdienstplanung. */
export interface MinistryOption {
    category: string
}

/** Antwort der Personensuche nach E-Mail. */
export interface PeopleEmailResponse {
    person: ListedPerson | null
}

/** Antwort der Personen- und Teamauswahl. */
export interface PeopleSelectResponse {
    users: Array<ListedPerson>
    teams: Array<TeamSummary>
}

/** Kontaktdaten einer Poolperson. */
export interface PoolUserSummary {
    id: number
    name: string
    phone: string | null
    email: string | null
}

/** Eingabe zum Anlegen einer Serienausnahme. */
export interface RecurrenceExceptionInput {
    kind: RecurrenceExceptionKind
    /** ISO-8601-Zeitpunkt in UTC. */
    original_starts_at?: string | null
    /** ISO-8601-Zeitpunkt in UTC. */
    starts_at?: string | null
    /** ISO-8601-Zeitpunkt in UTC. */
    ends_at?: string | null
    overrides?: Record<string, unknown> | null
    note?: string | null
}

/** Art einer dauerhaften Serienausnahme. */
export type RecurrenceExceptionKind = 'cancel' | 'move' | 'override' | 'add'

/** Antwortumschlag der Ausnahmenliste. */
export interface RecurrenceExceptionListResponse {
    data: Array<RecurrenceExceptionRecord>
}

/** Gespeicherte Serienausnahme. */
export interface RecurrenceExceptionRecord {
    id: number
    service_id: number
    kind: RecurrenceExceptionKind
    /** ISO-8601-Zeitpunkt in UTC. */
    original_starts_at?: string | null
    /** ISO-8601-Zeitpunkt in UTC. */
    original_ends_at?: string | null
    /** ISO-8601-Zeitpunkt in UTC. */
    starts_at?: string | null
    /** ISO-8601-Zeitpunkt in UTC. */
    ends_at?: string | null
    overrides?: Record<string, unknown>
    note?: string | null
}

/** Antwortumschlag einer einzelnen Ausnahme. */
export interface RecurrenceExceptionResponse {
    data: RecurrenceExceptionRecord
}

/** Ein aufgelöstes Vorkommen einer Serie. */
export interface RecurrenceOccurrence {
    recurrence_id: string
    /** ISO-8601-Zeitpunkt in UTC. */
    original_starts_at: string
    /** ISO-8601-Zeitpunkt in UTC. */
    original_ends_at: string
    /** ISO-8601-Zeitpunkt in UTC. */
    starts_at: string
    /** ISO-8601-Zeitpunkt in UTC. */
    ends_at: string
    all_day: boolean
    is_exception: boolean
    is_explicit_addition: boolean
    overrides: Record<string, unknown>
}

/** Eingabe der Serienvorschau. */
export interface RecurrencePreviewInput {
    rrule?: string | null
    /** ISO-8601-Zeitpunkt in UTC. */
    date?: string | null
    /** ISO-8601-Zeitpunkt in UTC. */
    end?: string | null
    is_allday?: boolean | null
    exclude_school_holidays?: boolean | null
    exclude_public_holidays?: boolean | null
    school_holiday_state?: string | null
    /** ISO-8601-Zeitpunkt in UTC. */
    from?: string | null
    /** ISO-8601-Zeitpunkt in UTC. */
    to?: string | null
}

/** Antwort der Serienvorschau. */
export interface RecurrencePreviewResponse {
    service_id: number
    coverage_complete: boolean
    warnings: Array<string>
    occurrences: Array<RecurrenceOccurrence>
}

/** Team mit seinen Mitgliedern. */
export interface TeamSummary {
    id: number
    name: string
    label?: string
    city_id?: number | null
    users: Array<ListedPerson>
    [key: string]: unknown
}

/** Return poolmaster assignments overlapping the requested pool period. */
export interface AbsencePoolmastersQuery {
    from: string
    to: string
}

/**
 * Ermittelt Poolmitglieder und deren Verfügbarkeit an einem gewählten Tag.
 *
 * Der aktive Dienst und die Gemeindezugehörigkeit werden bei jedem Abruf
 * erneut serverseitig geprüft.
 */
export interface FuneralAvailabilityMembersQuery {
    exclude_service_id?: number
}

/** Returns calendar read-model entries filtered and authorized for the current user. */
export interface CalendarEntriesQuery {
    from: string
    to: string
    types?: string
    source_types?: string
    city_ids?: string
    organization_ids?: string
    user_ids?: string
    tag_ids?: string
    busy?: boolean
}

/** Typisierte Zuordnung aller dokumentierten API-Operationen. */
export interface ApiOperations {
    absenceDestroy: {
        method: 'DELETE'
        path: '/absence/{absence}'
        query: never
        body: never
        response: void
    }
    absenceSetApproved: {
        method: 'POST'
        path: '/absence/{absence}/set-approved'
        query: never
        body: never
        response: AbsenceWorkflowRecord
    }
    setAbsenceChecked: {
        method: 'POST'
        path: '/absence/{absence}/set-checked'
        query: never
        body: never
        response: AbsenceWorkflowRecord
    }
    absencePoolmasters: {
        method: 'GET'
        path: '/absences/{absence}/poolmasters/period'
        query: AbsencePoolmastersQuery
        body: never
        response: AbsencePoolmasterPeriodResponse
    }
    funeralAvailabilityPools: {
        method: 'GET'
        path: '/funeral-availability/cities/{city}/pools'
        query: never
        body: never
        response: FuneralAvailabilityPoolsResponse
    }
    funeralAvailabilityAfterDuty: {
        method: 'GET'
        path: '/funeral-availability/pools/{poolmaster}/cities/{city}/pastors/{pastor}/after-duty'
        query: never
        body: never
        response: FuneralAfterDutyResponse
    }
    funeralAvailabilityPastorContext: {
        method: 'GET'
        path: '/funeral-availability/pools/{poolmaster}/cities/{city}/pastors/{pastor}/context'
        query: never
        body: never
        response: FuneralPastorContextResponse
    }
    funeralAvailabilityMembers: {
        method: 'GET'
        path: '/funeral-availability/pools/{poolmaster}/cities/{city}/{date}'
        query: FuneralAvailabilityMembersQuery
        body: never
        response: FuneralAvailabilityMembersResponse
    }
    getHealth: {
        method: 'GET'
        path: '/health'
        query: never
        body: never
        response: {
            status?: string
            app?: string
            db?: string
        }
    }
    calendarEntries: {
        method: 'GET'
        path: '/kalender/eintraege'
        query: CalendarEntriesQuery
        body: never
        response: CalendarEntriesResponse
    }
    ministriesList: {
        method: 'GET'
        path: '/ministries/list'
        query: never
        body: never
        response: Array<MinistryOption>
    }
    peopleActivate: {
        method: 'POST'
        path: '/people/activate/{user}/{city}'
        query: never
        body: never
        response: boolean
    }
    peopleEmail: {
        method: 'POST'
        path: '/people/email'
        query: never
        body: {
            email: string
        }
        response: PeopleEmailResponse
    }
    peopleSearch: {
        method: 'POST'
        path: '/people/search/{searchString}'
        query: never
        body: never
        response: Array<ListedPerson>
    }
    peopleSelect: {
        method: 'GET'
        path: '/people/select'
        query: never
        body: never
        response: PeopleSelectResponse
    }
    recurrenceExceptionsIndex: {
        method: 'GET'
        path: '/service/{service}/recurrence-exceptions'
        query: never
        body: never
        response: RecurrenceExceptionListResponse
    }
    recurrenceExceptionsStore: {
        method: 'POST'
        path: '/service/{service}/recurrence-exceptions'
        query: never
        body: RecurrenceExceptionInput
        response: RecurrenceExceptionResponse
    }
    recurrenceExceptionsDestroy: {
        method: 'DELETE'
        path: '/service/{service}/recurrence-exceptions/{exception}'
        query: never
        body: never
        response: void
    }
    recurrencePreview: {
        method: 'POST'
        path: '/service/{service}/recurrence-preview'
        query: never
        body: RecurrencePreviewInput
        response: RecurrencePreviewResponse
    }
    homeScreenTab: {
        method: 'GET'
        path: '/tab/{tab}'
        query: never
        body: never
        response: HomeScreenTabResponse
    }
    homeScreenTabCount: {
        method: 'GET'
        path: '/tab/{tab}/count'
        query: never
        body: never
        response: HomeScreenTabCountResponse
    }
}

/** Kennung einer dokumentierten API-Operation. */
export type ApiOperation = keyof ApiOperations
