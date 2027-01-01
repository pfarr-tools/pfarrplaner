/**
 * Fehlerverträge für Inertia und die JSON-API.
 */

/** Inertia liefert je Feld eine einzelne Validierungsnachricht. */
export interface InertiaValidationErrors {
    /** Fehlermeldung je Formularfeld. */
    [field: string]: string
}

/** Fehlerantwort einer Laravel-Validierung über Axios. */
export interface ApiValidationErrorResponse {
    /** Allgemeine Fehlermeldung. */
    message?: string
    /** Feldbezogene Validierungsfehler, je nach Aufruf als Text oder Liste. */
    errors?: Record<string, string[] | string>
}

/** Erfolgreiche Antwort mit einer Datennutzlast. */
export interface ApiDataResponse<TData> {
    /** Nutzdaten der Antwort. */
    data: TData
}

/** Erfolgreiche Antwort mit einer Listen-Nutzlast. */
export interface ApiListResponse<TItem> {
    /** Listeneinträge der Antwort. */
    data: TItem[]
}
