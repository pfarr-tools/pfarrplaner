import { createHash, createHmac } from 'node:crypto'

/**
 * Konfiguration der isolierten Browser-Testumgebung.
 *
 * @typedef {Object} E2eConfig
 * @property {string} baseURL Basis-URL der isolierten Testinstanz ohne abschließenden Schrägstrich.
 * @property {string|null} userId Kennung des für Browser-Tests freigegebenen Benutzers.
 * @property {string|null} serviceSlug Slug des für Anmeldungen freigegebenen Gottesdienstes.
 * @property {string|null} serviceId Kennung dieses Gottesdienstes für API-Prüfungen.
 * @property {string|null} offeringsUrl Signierte URL der öffentlichen Opfereingabe.
 * @property {{ host: string, port: number, appId: string, key: string, secret: string }|null} soketi Verbindungswerte des Projekt-Soketi.
 */

/**
 * Liest eine Pflicht-Umgebungsvariable und bricht bei einem leeren Wert ab.
 *
 * @param {string} name Name der Umgebungsvariablen.
 * @returns {string} Nicht leerer Wert der Variablen.
 */
export function requiredEnv(name) {
    const value = process.env[name]?.trim() ?? ''
    if (value === '') {
        throw new Error(`${name} muss für die E2E-Tests gesetzt sein.`)
    }
    return value
}

/**
 * Liest die E2E-Konfiguration aus der Umgebung und prüft die Mindestanforderungen.
 *
 * Die Anwendung wird ausschließlich über `PLAYWRIGHT_BASE_URL` erreicht; Ports
 * werden nicht im Testcode festgelegt. Optionale Fixtures bleiben `null`, damit
 * einzelne Tests mit einer verständlichen Meldung abbrechen können.
 *
 * @returns {E2eConfig} Geprüfte Konfiguration der Testumgebung.
 */
export function e2eConfig() {
    const baseURL = (process.env.PLAYWRIGHT_BASE_URL || process.env.APP_URL || '')
        .trim()
        .replace(/\/+$/, '')
    if (baseURL === '') {
        throw new Error('PLAYWRIGHT_BASE_URL (oder APP_URL) muss gesetzt sein.')
    }

    let soketi = null
    if (process.env.PLAYWRIGHT_SOKETI_HOST && process.env.PLAYWRIGHT_SOKETI_PORT) {
        const port = Number.parseInt(process.env.PLAYWRIGHT_SOKETI_PORT, 10)
        if (!Number.isInteger(port) || port <= 0) {
            throw new Error('PLAYWRIGHT_SOKETI_PORT muss eine gültige Portnummer sein.')
        }
        soketi = {
            host: process.env.PLAYWRIGHT_SOKETI_HOST,
            port,
            appId: process.env.PUSHER_APP_ID ?? 'pfarrplaner',
            key: requiredEnv('PUSHER_APP_KEY'),
            secret: requiredEnv('PUSHER_APP_SECRET'),
        }
    }

    return {
        baseURL,
        userId: process.env.PLAYWRIGHT_E2E_USER_ID?.trim() || null,
        serviceSlug: process.env.PLAYWRIGHT_E2E_SERVICE_SLUG?.trim() || null,
        serviceId: process.env.PLAYWRIGHT_E2E_SERVICE_ID?.trim() || null,
        offeringsUrl: process.env.PLAYWRIGHT_E2E_OFFERINGS_URL?.trim() || null,
        soketi,
    }
}

/**
 * Erzeugt eine absolute URL relativ zur konfigurierten Basis-URL.
 *
 * @param {E2eConfig} config Geprüfte E2E-Konfiguration.
 * @param {string} path Pfad oder vollständige relative URL.
 * @returns {string} Absolute URL ohne doppelte Schrägstriche.
 */
export function absoluteUrl(config, path) {
    return `${config.baseURL}/${path.replace(/^\/+/, '')}`
}

/**
 * Meldet den konfigurierten Testbenutzer über die bewusst geschützten Dusk-Hilfsrouten an.
 *
 * Die Hilfsrouten sind nur in der isolierten E2E-Umgebung mit `APP_ENV=dusk` und
 * `DUSK_ENABLED=true` erreichbar. Eine 404 bedeutet daher eine falsch verdrahtete
 * Testumgebung und darf nicht als erfolgreiche Anmeldung gewertet werden. Die
 * Dusk-Route antwortet bewusst ohne Umleitung und bleibt auf `/_dusk/login/…`;
 * der Anmeldestatus wird deshalb über eine geschützte Folgeseite geprüft, nicht
 * über einen Teilstring der URL (der Pfad `_dusk/login` enthält `/login`).
 *
 * @param {import('@playwright/test').Page} page Browser-Seite der anzumeldenden Sitzung.
 * @param {E2eConfig} config Geprüfte E2E-Konfiguration.
 * @returns {Promise<void>} Nichts; bei einer fehlgeschlagenen Anmeldung wird abgebrochen.
 */
export async function loginAsConfiguredUser(page, config) {
    if (config.userId === null) {
        throw new Error('PLAYWRIGHT_E2E_USER_ID muss für authentifizierte E2E-Tests gesetzt sein.')
    }

    const response = await page.goto(
        absoluteUrl(config, `/_dusk/login/${encodeURIComponent(config.userId)}`),
    )
    if (response === null || response.status() >= 400) {
        throw new Error(
            'Anmeldung über /_dusk/login fehlgeschlagen. Die isolierte E2E-Umgebung ' +
                'muss APP_ENV=dusk und DUSK_ENABLED=true verwenden.',
        )
    }

    const home = await page.goto(absoluteUrl(config, '/'))
    if (home === null || home.status() >= 400) {
        throw new Error('Die geschützte Startseite ist nach der Dusk-Anmeldung nicht erreichbar.')
    }
    await page.waitForLoadState('networkidle')
    const loggedIn = await page.evaluate(() => window.Laravel?.loggedIn === true)
    if (!loggedIn || new URL(page.url()).pathname === '/login') {
        throw new Error(
            'Die E2E-Sitzung wurde nicht angemeldet und befindet sich weiterhin auf /login.',
        )
    }
}

/**
 * Liest ein CSRF-Token aus der laufenden Sitzung für API-Schreibzugriffe.
 *
 * @param {import('@playwright/test').BrowserContext} context Kontext mit der angemeldeten Sitzung.
 * @param {E2eConfig} config Geprüfte E2E-Konfiguration.
 * @returns {Promise<string>} CSRF-Token der Sitzung.
 */
export async function csrfToken(context, config) {
    const response = await context.request.get(absoluteUrl(config, '/csrf-token'))
    if (!response.ok()) {
        throw new Error(`CSRF-Token konnte nicht gelesen werden (HTTP ${response.status()}).`)
    }
    const data = await response.json()
    const token = data?.token
    if (typeof token !== 'string' || token === '') {
        throw new Error('Die CSRF-Antwort enthält kein Token.')
    }
    return token
}

/**
 * Publiziert einen signierten Test-Event über die HTTP-API des Projekt-Soketi.
 *
 * Der Ablauf entspricht `scripts/test-soketi.mjs` und dient als Vorabprüfung,
 * dass WebSocket-Broadcasting in der Testumgebung tatsächlich erreichbar ist.
 *
 * @param {E2eConfig} config Geprüfte E2E-Konfiguration mit Soketi-Zugangsdaten.
 * @param {string} eventName Name des zu publizierenden Events.
 * @returns {Promise<void>} Nichts; bei einem fehlgeschlagenen Publish wird abgebrochen.
 */
export async function publishSoketiTestEvent(config, eventName) {
    if (config.soketi === null) {
        throw new Error(
            'PLAYWRIGHT_SOKETI_HOST und PLAYWRIGHT_SOKETI_PORT müssen für WebSocket-Tests gesetzt sein.',
        )
    }
    const { host, port, appId, key, secret } = config.soketi
    const channel = `pfarrplaner-e2e-${Date.now()}`
    const body = JSON.stringify({
        name: eventName,
        channels: [channel],
        data: JSON.stringify({ ok: true, source: 'pfarrplaner-e2e' }),
    })
    const params = {
        auth_key: key,
        auth_timestamp: String(Math.floor(Date.now() / 1000)),
        auth_version: '1.0',
        body_md5: createHash('md5').update(body).digest('hex'),
    }
    const query = Object.keys(params)
        .sort()
        .map((name) => `${encodeURIComponent(name)}=${encodeURIComponent(params[name] ?? '')}`)
        .join('&')
    const path = `/apps/${encodeURIComponent(appId)}/events`
    const signature = createHmac('sha256', secret).update(`POST\n${path}\n${query}`).digest('hex')
    const url = `http://${host}:${port}${path}?${query}&auth_signature=${signature}`

    const response = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body,
    })
    if (!response.ok) {
        throw new Error(`Soketi-Publish fehlgeschlagen (HTTP ${response.status}).`)
    }
}
