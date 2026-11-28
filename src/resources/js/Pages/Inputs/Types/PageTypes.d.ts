/**
 * Typen für serverseitig geteilte Inertia-Seiten-Props in den Eingabe-,
 * Report- und Riten-Seiten.
 */

/** Daten des aktuell angemeldeten Benutzers. */
export interface CurrentUser {
    /** Benutzer-ID. */
    id: number
    /** Anzeigename. */
    name: string
    /** API-Token des Benutzers. */
    api_token: string
    /** Gibt an, ob der Benutzer Pfarrer ist. */
    isPastor: boolean
    /** Gibt an, ob der Benutzer Administrator ist. */
    isAdmin: boolean
    /** Gibt an, ob der Benutzer Superadministrator ist. */
    isSuperAdmin: boolean
    /** Gibt an, ob der Benutzer lokaler Administrator ist. */
    isLocalAdmin: boolean
    /** Weitere vom Server gelieferte Benutzerfelder. */
    [key: string]: unknown
}

/** Beschriftungen aus den Übersetzungen des Servers. */
export interface PageLabels {
    /** Beschriftung für Pfarrer. */
    pastor: string
    /** Beschriftung für Organist. */
    organist: string
    /** Beschriftung für Küster. */
    sacristan: string
    /** Beschriftung für Prädikant. */
    predicant: string
    /** Weitere Beschriftungen. */
    [key: string]: string
}

/** Ein Gottesdienst in den Eingabeassistenten. */
export interface ServiceRecord {
    /** Slug des Gottesdienstes. */
    slug: string
    /** Datum des Gottesdienstes. */
    date: string
    /** Weitere Felder des Gottesdienstes. */
    [key: string]: unknown
}

/** Ein Ort in den Auswahllisten der Eingabeassistenten. */
export interface LocationRecord {
    /** Orts-ID. */
    id: number
    /** Anzeigename des Ortes. */
    name: string
    /** Standard-Uhrzeit des Ortes. */
    default_time?: string
    /** KonfiApp-Typ des Ortes. */
    konfiapp_default_type?: string | null
    /** Gemeinde-ID des Ortes. */
    city_id: number
    /** Gemeinde des Ortes. */
    city: { konfiapp_default_type?: string | null; [key: string]: unknown }
    /** Weitere Felder des Ortes. */
    [key: string]: unknown
}

/** Ein berechneter Gottesdienst im Assistenten für mehrere Gottesdienste. */
export interface GeneratedService {
    /** Datum des Gottesdienstes. */
    date: import('dayjs').Dayjs
    /** Uhrzeit des Gottesdienstes. */
    time: string
    /** Angezeigter Ort. */
    locationText: string
    /** Orts-ID. */
    location: number | null
}

/** Ein Gottesdienst im Opfergeld-Assistenten. */
export interface OfferingService {
    /** Gottesdienst-ID. */
    id: number
    /** Slug des Gottesdienstes. */
    slug: string
    /** Datum des Gottesdienstes. */
    date: string
    /** Gemeinde des Gottesdienstes. */
    city: { name: string; [key: string]: unknown }
    /** Opferziel. */
    offering_goal?: string | null
    /** Art des Opfers. */
    offering_type?: string | null
    /** Opfertext. */
    offering_text?: string | null
    /** Opferbeschreibung. */
    offering_description?: string | null
    /** Erster Opferzähler. */
    offerings_counter1?: string | null
    /** Zweiter Opferzähler. */
    offerings_counter2?: string | null
    /** Opferbetrag. */
    offering_amount?: string | null
    /** Weitere Felder des Gottesdienstes. */
    [key: string]: unknown
}

/** Ein Gottesdienst im Planungsassistenten. */
export interface PlanningService {
    /** Zugeordnete Personen je Dienst. */
    ministries: Record<string, Array<{ id: number | string }>>
    /** Slug des Gottesdienstes. */
    slug: string
    /** Anzeigedatum. */
    date: string
    /** Datum als Zahl zum Sortieren. */
    rawDate: string
    /** Wochentag. */
    day: string
    /** Angezeigter Ort. */
    locationText: string
    /** Angezeigte Uhrzeit. */
    timeText: string
    /** Gemeinde. */
    city: string
}

/** Zwischengespeicherte Änderungen an einem Planungsgottesdienst. */
export interface PlanningServiceSnapshot {
    /** Slug des Gottesdienstes. */
    slug: string
    /** Zugeordnete Personen je Dienst. */
    ministries: Record<string, unknown[]>
}

/** Komponente mit dem PfarrplanerAPI-Mixin. */
export interface ApiComponent {
    /** Gibt den cookie-authentifizierten Axios-Client zurück. */
    $api(): import('axios').AxiosInstance
}

/** Ein Benutzer in den Auswahllisten der Eingabeassistenten. */
export interface UserRecord {
    /** Benutzer-ID. */
    id: number
    /** Anzeigename. */
    name: string
    /** E-Mail-Adresse. */
    email?: string
    /** Weitere Felder des Benutzers. */
    [key: string]: unknown
}

/** Von Inertia mit jeder Seite geteilte Props. */
export interface PageProps {
    /** Aktuell angemeldeter Benutzer. */
    currentUser: { data: CurrentUser }
    /** Beschriftungen. */
    labels: PageLabels
    /** Benutzereinstellungen. */
    settings: Record<string, unknown>
    /** Weitere geteilte Props. */
    [key: string]: unknown
}
