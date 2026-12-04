/**
 * Typen für die Benutzerverwaltung und den Assistenten für doppelte Einträge.
 */

/** Kirchengemeinde im Kontext eines Benutzerkontos. */
export interface UserCity {
    /** Primärschlüssel. */
    id: number | string
    /** Name der Kirchengemeinde. */
    name: string
}

/** Benutzerkonto, das als Duplikat eines anderen Eintrags in Frage kommt. */
export interface DuplicateUser {
    /** Primärschlüssel. */
    id: number | string
    /** Anzeigename. */
    fullNameText?: string
    /** E-Mail-Adresse. */
    email?: string
    /** Kennzeichnet ein Benutzerkonto mit Login-Möglichkeit. */
    isOfficialUser?: boolean
    /** Zugehörige Kirchengemeinden. */
    home_cities?: UserCity[]
    /** Berechtigungsbereiche. */
    city_scopes?: UserCity[]
    /** Titel des Benutzers. */
    title?: string
    /** Vorname. */
    first_name?: string
    /** Nachname. */
    last_name?: string
    /** Weitere Duplikate des Eintrags. */
    duplicates?: DuplicateUser[]
}

/** Ein Duplikat, das zur Zusammenführung ausgewählt wurde. */
export interface SelectedDuplicate extends DuplicateUser {
    /** Ob das Duplikat in die Zusammenführung einbezogen wird. */
    selected: boolean
}

/** Eintrag im Assistenten mit bearbeitbaren Namensfeldern. */
export interface WizardPerson extends DuplicateUser {
    /** Bearbeitbarer Titel. */
    editTitle: string
    /** Bearbeitbarer Vorname. */
    editFirstName: string
    /** Bearbeitbarer Nachname. */
    editLastName: string
    /** Ausgewählte Duplikate. */
    duplicates: SelectedDuplicate[]
}

/** Benutzerkonto im Editor, einschließlich der reduzierten Auswahllisten. */
export type EditorUser = {
    /** Primärschlüssel; fehlt bei einem neuen Benutzerkonto. */
    id?: number | string
    /** Anzeigename. */
    name?: string
    /** E-Mail-Adresse (zugleich Benutzername). */
    email?: string
    /** Kennzeichnet ein Benutzerkonto mit Login-Möglichkeit. */
    isOfficialUser?: boolean
    /** Kennzeichnet ein Super-Admin-Konto. */
    isSuperAdmin?: boolean
    /** Urlaubsverwaltung durch diese Person erlauben. */
    manage_absences?: boolean
    /** Urlaub im Gottesdienstplaner anzeigen. */
    show_vacations_with_services?: boolean
    /** Urlaubsvertretung erforderlich. */
    needs_replacement?: boolean
    /** Heimatkirchengemeinden. */
    home_cities?: Array<number | string | { id: number | string }>
    /** Pfarrämter. */
    parishes?: Array<number | string | { id: number | string }>
    /** Benutzerrollen. */
    roles?: Array<number | string | { id: number | string }>
    /** Kirchengemeinden. */
    cities?: Array<number | string | { id: number | string }>
    /** Beschreibbare Kirchengemeinden. */
    writable_cities?: Array<number | string | { id: number | string }>
    /** Administrierte Kirchengemeinden. */
    admin_cities?: Array<number | string | { id: number | string }>
    /** Prüferinnen und Prüfer für Abwesenheiten. */
    vacation_admins?: Array<number | string | { id: number | string }>
    /** Genehmigerinnen und Genehmiger für Abwesenheiten. */
    vacation_approvers?: Array<number | string | { id: number | string }>
    /** Im Urlaubsplaner sichtbare Pools. */
    visible_pools?: Array<number | string | { id: number | string }>
    /** Weitere Benutzerfelder. */
    [key: string]: unknown
}

/** Benutzereinstellungen mit den vom Editor verwalteten Standardwerten. */
export type UserSettings = {
    /** Beliebige weitere Einstellung. */
    [key: string]: unknown
    /** Kennung des Startbildschirms. */
    homeScreen?: string
    /** Konfiguration des Startbildschirms. */
    homeScreenConfig?: {
        wizardButtons?: boolean
        showReplacements?: boolean
    }
    /** Konfiguration der Startbildschirm-Reiter. */
    homeScreenTabsConfig?: {
        tabs?: unknown[]
    }
    /** Aktivierte Module je Gruppenkennung. */
    modules?: Record<string, number | boolean>
}

/** Berechtigungsstufe einer Kirchengemeinde. */
export type CityPermissionValue = {
    /** Berechtigungscode (n, r, w oder a). */
    permission: string
}

/** Benachrichtigungseinstellung einer Kirchengemeinde. */
export type SubscriptionValue = {
    /** Typ der Benachrichtigung. */
    subscription_type: number | string
}

/** Eine vom Assistenten an das Backend gesendete Zusammenführungsgruppe. */
export type FixGroup = {
    /** Primärschlüssel des zu behaltenden Eintrags. */
    target_id: number | string
    /** Primärschlüssel der zu löschenden Duplikate. */
    source_ids: Array<number | string>
    /** Korrigierte Namensfelder. */
    name_update: {
        title: string
        first_name: string
        last_name: string
    }
}
