/**
 * Zentraler Vertrag für die von Laravel geteilten Inertia-Props.
 *
 * Die Schlüssel entsprechen `HandleInertiaRequests::share()`. Ändert sich das
 * Backend, schlägt der PHP-Key-Test fehl; fehlt ein Schlüssel hier, schlägt
 * `vue-tsc` fehl.
 */
import type { CurrentUser, PageLabels } from '@/Pages/Inputs/Types/PageTypes'
import type { InertiaValidationErrors } from './apiErrors'

/** Geteilte Props, die für Gäste und angemeldete Nutzer vorhanden sind. */
export interface SharedPageProps {
    /** Anwendungsname aus der Konfiguration. */
    appName: string
    /** Anbieter-Kennung der Installation. */
    appProvider: string
    /** CSRF-Token für Formulare. */
    csrfToken: string
    /** Validierungsfehler der aktuellen Seite je Formularfeld. */
    errors: InertiaValidationErrors
    /** Flash-Nachrichten aus der Session. */
    flash: {
        message?: unknown
        status?: unknown
        type?: unknown
        success?: unknown
        info?: unknown
        warning?: unknown
        error?: unknown
    }
    /** Entwicklungsmodus. */
    dev: boolean
    /** Demo-Modus. */
    demo: boolean | null
    /** Paketinformationen des Builds. */
    package: Record<string, unknown>
    /** Aktueller Routenname. */
    route: string | null
    /** Aktueller Routenname (Alias für `route`). */
    currentRoute: string | null
    /** Kapitel des passenden Handbuchs. */
    helpPage: string
    /** Basis-URL der Handbücher. */
    manualBaseUrl: string
    /** Anwendungsversion. */
    version: string
    /** Ob Bilder aus Pixabay eingebunden werden dürfen. */
    pixabayEnabled: boolean
    /** Aktiver Tab der Anwendung. */
    activeTab: string
    /** Beschriftungen aus der Konfiguration. */
    labels: PageLabels
    /** Verfügbare Bibelübersetzungen. */
    bible: { versions: string[] }
}

/** Zusätzliche Props für angemeldete Nutzer. */
export interface AuthenticatedPageProps extends SharedPageProps {
    /** Angemeldeter Benutzer im UserResource-Envelope. */
    currentUser: { data: CurrentUser } | null
    /** Aktive Session-ID. */
    sessionId: string
    /** Menüeinträge der Seitenleiste. */
    menu: unknown[]
    /** Benutzereinstellungen. */
    settings: Record<string, unknown>
    /** Once-in-a-lifetime Hinweise. */
    interstitials: unknown[]
    /** Rückkehrmöglichkeit nach dem Admin-User-Switch. */
    adminUserSwitchBack: boolean
}

declare module '@inertiajs/core' {
    interface PageProps extends SharedPageProps {
        currentUser?: { data: CurrentUser } | null
        sessionId?: string
        menu?: unknown[]
        settings?: Record<string, unknown>
        interstitials?: unknown[]
        adminUserSwitchBack?: boolean
    }
}
