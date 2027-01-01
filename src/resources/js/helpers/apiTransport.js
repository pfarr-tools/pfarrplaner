/**
 * Gemeinsame Transporthelfer für typisierte API-Clients.
 */

/**
 * @typedef {(() => import('axios').AxiosInstance) | import('axios').AxiosInstance} ApiClientSource
 */

/**
 * Löst den API-Client aus einem Mixin-Getter oder einer fertigen Instanz auf.
 *
 * @param {ApiClientSource} source API-Getter des Mixins oder Axios-Instanz.
 * @returns {import('axios').AxiosInstance} Aufgelöster Axios-Client.
 */
export function resolveApiClientSource(source) {
    if (typeof source === 'function' && !('get' in source)) {
        return /** @type {() => import('axios').AxiosInstance} */ (source)()
    }
    return /** @type {import('axios').AxiosInstance} */ (source)
}

/**
 * Prüft, ob ein Wert ein nicht-null Objekt ist.
 *
 * @param {unknown} value Zu prüfender Wert.
 * @returns {value is Record<string, unknown>} Ob der Wert ein Objekt ist.
 */
export function isRecord(value) {
    return typeof value === 'object' && value !== null && !Array.isArray(value)
}
