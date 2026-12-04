import Echo from 'laravel-echo'
import Pusher from 'pusher-js'

/** Browser event used to deliver realtime updates across Vite chunks. */
export const SERVICE_REALTIME_CHANGED_EVENT = 'pfarrplaner:service-changed'

/**
 * Soketi connection settings exposed by the Laravel layout.
 *
 * `scheme` describes the configured server connection. On an HTTPS page the
 * browser always uses TLS, regardless of that hint, so a misconfigured
 * internal scheme cannot create a mixed-content WebSocket connection.
 *
 * @typedef {{ key: string, host: string, port: number, cluster?: string, scheme?: string }} RealtimeConfig
 */

/**
 * Browser globals supplied by the layout and the Pusher bundle.
 * @typedef {Window & { Laravel?: { realtime?: RealtimeConfig }, Pusher?: typeof Pusher }} RealtimeWindow
 */

/**
 * Echo client configured for the Soketi pusher broadcaster.
 * @typedef {Echo<'pusher'>} ServiceEcho
 */

/**
 * Inertia page props that may contain the authenticated user.
 * @typedef {{ currentUser?: { data?: { cities?: unknown[] } } }} ServiceRealtimePageProps
 */

/**
 * Log global subscription failures reported by Pusher.
 *
 * @param {string} event Received event name.
 * @param {unknown} data Event payload.
 * @returns {void}
 */
function logSubscriptionError(event, data) {
    if (event === 'pusher:subscription_error') {
        console.error('[Pfarrplaner] Realtime subscription failed', data)
    }
}

/**
 * Log connection failures reported by Pusher.
 *
 * @param {unknown} error Connection error.
 * @returns {void}
 */
function logConnectionError(error) {
    console.error('[Pfarrplaner] Realtime connection failed', error)
}

/**
 * Create the browser-side Echo client for the configured Soketi server.
 *
 * @returns {ServiceEcho|null} Echo client or null when realtime is not configured.
 */
export function createServiceRealtime() {
    const browser = /** @type {RealtimeWindow} */ (window)
    const config = browser.Laravel?.realtime
    if (!config?.key || !config?.host || !config?.port) return null

    browser.Pusher = Pusher

    // Die Seite entscheidet über TLS: auf HTTPS darf kein ws:// entstehen,
    // selbst wenn die Serverkonfiguration noch http meldet.
    const useTls = browser.location?.protocol === 'https:' || config.scheme === 'https'

    const echo = new Echo({
        broadcaster: 'pusher',
        key: config.key,
        cluster: config.cluster || 'mt1',
        wsHost: config.host,
        wsPort: config.port,
        wssPort: config.port,
        forceTLS: useTls,
        enabledTransports: useTls ? ['wss'] : ['ws'],
        authEndpoint: '/broadcasting/auth',
        auth: {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        },
    })

    echo.connector?.pusher?.bind_global?.(logSubscriptionError)
    echo.connector?.pusher?.connection?.bind?.('error', logConnectionError)

    return echo
}

/**
 * Dispatch a realtime service change to the application.
 *
 * @param {unknown} payload Event payload sent by the broadcasting server.
 * @returns {void}
 */
function dispatchServiceChange(payload) {
    window.dispatchEvent(
        new window.CustomEvent(SERVICE_REALTIME_CHANGED_EVENT, { detail: payload }),
    )
}

/**
 * Start subscriptions for all cities visible to the current user.
 *
 * @param {ServiceEcho|null} echo Echo client.
 * @param {number[]} cityIds Visible city identifiers.
 * @returns {Function} Cleanup function.
 */
function subscribeToServiceChanges(echo, cityIds) {
    if (!echo) return () => {}

    const channelNames = cityIds.map((cityId) => `services.city.${cityId}`)
    channelNames.forEach((channelName) =>
        echo.private(channelName).listen('.service.changed', dispatchServiceChange),
    )

    return () => channelNames.forEach((channelName) => echo.leave(channelName))
}

/**
 * Initialize the application-wide service realtime connection.
 *
 * @param {unknown} pageProps Initial Inertia page props.
 * @returns {Function} Cleanup function.
 */
export function initializeServiceRealtime(pageProps) {
    const props = /** @type {ServiceRealtimePageProps} */ (/** @type {unknown} */ (pageProps ?? {}))
    const user = props.currentUser?.data
    const cities = Array.isArray(user?.cities) ? user.cities : []
    const echo = createServiceRealtime()

    return subscribeToServiceChanges(echo, cities.map(Number))
}
