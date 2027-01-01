/**
 * Typisierte Datenverträge für Serienvorschau und dauerhafte Serienausnahmen.
 */

/** Eingabe der Serienvorschau. */
export interface RecurrencePreviewInput {
    /** RRULE-Regel. */
    rrule?: string | null
    /** Beginn der ersten Serie. */
    date?: string | Date | null
    /** Ende der Serie. */
    end?: string | Date | null
    /** Ganztägige Serie. */
    is_allday?: boolean
    /** Schulferien auslassen. */
    exclude_school_holidays?: boolean
    /** Gesetzliche Feiertage auslassen. */
    exclude_public_holidays?: boolean
    /** Bundesland der Ferienregeln. */
    school_holiday_state?: string | null
    /** Optionaler Vorschau-Beginn. */
    from?: string | null
    /** Optionales Vorschau-Ende. */
    to?: string | null
}

/** Ein aufgelöstes Vorkommen einer Serie. */
export interface RecurrenceOccurrence {
    /** Stabile Ursprungs-ID in lokaler Zeit. */
    recurrence_id: string
    /** Ursprünglicher Beginn als ISO-Zeitpunkt. */
    original_starts_at: string
    /** Ursprüngliches Ende als ISO-Zeitpunkt. */
    original_ends_at: string
    /** Tatsächlicher Beginn als ISO-Zeitpunkt. */
    starts_at: string
    /** Tatsächliches Ende als ISO-Zeitpunkt. */
    ends_at: string
    /** Ganztägiges Vorkommen. */
    all_day: boolean
    /** Individuelle Ausnahme. */
    is_exception: boolean
    /** Ausdrücklich hinzugefügter Zusatztermin. */
    is_explicit_addition: boolean
    /** Feldüberschreibungen. */
    overrides: Record<string, unknown>
}

/** Antwort der Serienvorschau. */
export interface RecurrencePreviewResponse {
    /** Kennung des Gottesdiensts. */
    service_id: number | string
    /** Ob die Ferien-/Feiertagsabdeckung vollständig ist. */
    coverage_complete: boolean
    /** Hinweise auf fehlende Abdeckung. */
    warnings: string[]
    /** Aufgelöste Vorkommen. */
    occurrences: RecurrenceOccurrence[]
}

/** Art einer dauerhaften Serienausnahme. */
export type RecurrenceExceptionKind = 'cancel' | 'move' | 'override' | 'add'

/** Eingabe zum Anlegen einer Serienausnahme. */
export interface RecurrenceExceptionInput {
    /** Ausnahmeart. */
    kind: RecurrenceExceptionKind
    /** Ursprünglicher Serienbeginn. */
    original_starts_at?: string | null
    /** Neuer Beginn. */
    starts_at?: string | null
    /** Neues Ende. */
    ends_at?: string | null
    /** Feldüberschreibungen. */
    overrides?: Record<string, unknown> | null
    /** Notiz. */
    note?: string | null
}

/** Gespeicherte Serienausnahme. */
export interface RecurrenceExceptionRecord extends RecurrenceExceptionInput {
    /** Kennung der Ausnahme. */
    id: number | string
    /** Gottesdienst-ID. */
    service_id: number | string
    /** Tatsächlich gespeicherte Ausnahmeart. */
    kind: RecurrenceExceptionKind
    /** Notiz oder null. */
    note?: string | null
    /** Überschreibungen. */
    overrides?: Record<string, unknown>
}

/** Antwortumschlag der Ausnahmenliste. */
export interface RecurrenceExceptionListResponse {
    data: RecurrenceExceptionRecord[]
}

/** Antwortumschlag einer einzelnen Ausnahme. */
export interface RecurrenceExceptionResponse {
    data: RecurrenceExceptionRecord
}
