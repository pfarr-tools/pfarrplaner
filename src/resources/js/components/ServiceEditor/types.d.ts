/**
 * Shared type declarations for the service editor components.
 *
 * The components use the Vue options API with JSDoc type checking. These
 * interfaces describe the shapes of the objects passed around between the
 * editor tabs so that callbacks and computed values can be typed precisely.
 */

/** A file attached to a service or to a rite. */
export interface ServiceAttachment {
    id?: number | string
    file?: string
    title?: string | null
    cut?: string | null
    mimeType?: string | null
    url?: string | null
    type?: string | null
    key?: string
    size?: string
    extension?: string
    icon?: string
    configurationComponent?: string
    configurationCloseOnly?: boolean
}

/** A person that can be assigned to a service. */
export interface ServicePerson {
    id: number | string
    name: string
}

/** A predefined image cut offered by the uploader. */
export interface AdsImagePreset {
    cut: string
    title: string
    width: number
    height: number
    aspectRatio: number
}

/** The stored advertising configuration for one channel. */
export interface AdConfig {
    slug?: string
    offset: number | null
    ad_text: string | null
}

/** One card in the publication overview of the ads tab. */
export interface AdPublication {
    key: string
    name: string
    isGeneral: boolean
    config: { offset: number | null }
    text: string
    preset: AdsImagePreset | null
    attachment: ServiceAttachment | null
}

/** Minimal shape shared by liturgy sheets and generated attachments. */
export interface DownloadableAttachment {
    key?: string
    title?: string | null
    configurationPage?: boolean
    configurationCloseOnly?: boolean
}

/** A liturgy sheet that can be downloaded or configured. */
export interface LiturgySheet {
    key: string
    title: string
    isNotAFile?: boolean
    configurationComponent?: string
    configurationPage?: boolean
    configurationCloseOnly?: boolean
}

/** An online registration for a service. */
export interface Booking {
    id: number | string
    name: string
    first_name?: string
    number: number | string
    contact?: string
    email?: string
    created_at: string | null
    code: string
    fixed_seat?: string | null
}

/** The parts of a service needed by the recurrence editor. */
export interface RecurrentService {
    id?: number | string
    date: string | Date | null
    rrule: string
    exclude_school_holidays?: boolean
    exclude_public_holidays?: boolean
    school_holiday_state?: string | null
}

/** The parsed state of the recurrence editor. */
export interface RecurrenceOptions {
    freq: string
    interval: string | number
    byday: string
    bymonthday: number | string | null
    bysetpos: number | string | null
    monthMode: string
    repeatMode: string
    until: string | null
    count: number | string | null
    byyearday: number | string | null
    bymonth: number | string | null
}

/** Localized labels provided by the Inertia page props. */
export interface ServiceLabels {
    pastor: string
    predicant: string
    organist: string
    sacristan: string
}

/** A city (parish) with the settings used by the editor tabs. */
export interface ServiceCity {
    id: number | string
    /** Ob ein KonfiApp-Schlüssel hinterlegt ist, ohne den Wert zu enthalten. */
    hasKonfiAppKey?: boolean
    /** Ob ein Google-Zugriffstoken hinterlegt ist, ohne den Wert zu enthalten. */
    hasGoogleToken?: boolean
    default_ministries?: string[]
    default_offering_url?: string | null
    cc_default_location?: string | null
}

/** People grouped by their ministry description. */
export type MinistryCategories = Record<string, ServicePerson[]>
