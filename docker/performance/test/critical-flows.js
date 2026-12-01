import http from 'k6/http'
import { check } from 'k6'

/**
 * Lasttest für fachkritische Endpunkte gegen die isolierte Testinstanz.
 *
 * Der Anmeldefluss läuft über den Demologin der Testinstanz. Er wird je
 * virtueller Benutzerin nur einmal ausgeführt, weil die Anwendung den
 * Demologin pro IP auf sechs Versuche pro Minute begrenzt. Danach wird die
 * geschützte Kalenderansicht mit derselben Session wiederholt abgefragt.
 *
 * @returns {import('k6').Options} Lastprofil und Schwellenwerte.
 */
export const options = {
  vus: Number(__ENV.PERFORMANCE_VUS || 5),
  duration: __ENV.PERFORMANCE_DURATION || '2m',
  thresholds: {
    http_req_duration: ['p(95)<1000'],
    'http_req_duration{endpoint:login-page}': ['p(95)<1000'],
    'http_req_duration{endpoint:login}': ['p(95)<1000'],
    'http_req_duration{endpoint:calendar}': ['p(95)<1200'],
    http_req_failed: ['rate<0.01'],
    checks: ['rate>0.99'],
  },
}

/** Name des Session-Cookies gemäß config/session.php und APP_NAME "Pfarrplaner". */
const SESSION_COOKIE_NAME = 'pfarrplaner_session'

/**
 * Session-Cookie-Wert der jeweiligen virtuellen Benutzerin.
 *
 * k6 2.x setzt den Cookie-Speicher bei jeder Iteration zurück. Der Wert wird
 * daher im Modulzustand gehalten und zu Beginn jeder Iteration wieder in den
 * Cookie-Speicher eingesetzt, damit der Demologin nur einmal je Benutzerin
 * nötig ist und der Throttle von sechs Anmeldungen pro Minute und IP greift.
 *
 * @type {string}
 */
let sessionCookieValue = ''

/**
 * Liest das CSRF-Token aus dem Cookie-Speicher der virtuellen Benutzerin.
 *
 * k6 2.x stellt am Jar nur cookiesForURL() bereit. Die Methode liefert eine
 * Zuordnung von Cookiename zu einer Liste von Cookie-Werten; ältere k6-Versionen
 * boten stattdessen cookies() mit Cookie-Objekten an.
 *
 * @param {ReturnType<typeof http.cookieJar>} jar Cookie-Speicher der virtuellen Benutzerin.
 * @param {string} url URL, für die der Cookie-Speicher abgefragt wird.
 * @returns {string} Dekodiertes XSRF-TOKEN oder ein leerer Text.
 */
function readCsrfToken(jar, url) {
  const values = jar.cookiesForURL(url)['XSRF-TOKEN'] || []
  return values.length ? decodeURIComponent(values[0]) : ''
}

/**
 * Prüft, ob der Cookie-Speicher bereits eine angemeldete Session enthält.
 *
 * @param {ReturnType<typeof http.cookieJar>} jar Cookie-Speicher der virtuellen Benutzerin.
 * @param {string} url URL, für die der Cookie-Speicher abgefragt wird.
 * @returns {boolean} True, wenn der Session-Cookie vorhanden ist.
 */
function hasSessionCookie(jar, url) {
  const values = jar.cookiesForURL(url)[SESSION_COOKIE_NAME] || []
  return values.length > 0
}

/**
 * Setzt den gemerkten Session-Cookie in den Cookie-Speicher der Iteration.
 *
 * Die Signatur der installierten k6-Version lautet set(url, name, value,
 * options). max_age entspricht der Session-Lebensdauer von 120 Minuten in der
 * Testinstanz.
 *
 * @param {ReturnType<typeof http.cookieJar>} jar Cookie-Speicher der virtuellen Benutzerin.
 * @param {string} url Basis-URL der isolierten Testinstanz.
 * @returns {void} Kein Rückgabewert; der Cookie-Speicher wird verändert.
 */
function restoreSessionCookie(jar, url) {
  if (sessionCookieValue) {
    jar.set(url, SESSION_COOKIE_NAME, sessionCookieValue, {
      path: '/',
      max_age: 7200,
      http_only: true,
    })
  }
}

/**
 * Prüft, ob die Anmeldung ins Anwendungshauptmenü weiterleitet.
 *
 * Laravel liefert je nach Redirect-Implementierung entweder den Pfad "/",
 * die Basis-URL ohne oder die Basis-URL mit abschließendem Schrägstrich.
 *
 * @param {import('k6').Response} response Antwort auf den Demologin.
 * @param {string} baseUrl Basis-URL der isolierten Testinstanz.
 * @returns {boolean} True, wenn die Weiterleitung ins Hauptmenü zeigt.
 */
function isDashboardRedirect(response, baseUrl) {
  const location = response.headers.Location
  return location === '/' || location === baseUrl || location === `${baseUrl}/`
}

/**
 * Meldet eine virtuelle Benutzerin über den Demologin der Testinstanz an.
 *
 * @param {string} baseUrl Basis-URL der isolierten Testinstanz.
 * @param {string} email Adresse des gesetzten Testkontos.
 * @returns {boolean} Ob Anmeldeseite und Anmeldung erfolgreich waren.
 */
function signIn(baseUrl, email) {
  const jar = http.cookieJar()
  const loginPageUrl = `${baseUrl}/login`
  const loginPage = http.get(loginPageUrl, {
    tags: { endpoint: 'login-page' },
  })
  const pageOk = check(loginPage, {
    'Anmeldeseite antwortet mit HTTP 200': (response) => response.status === 200,
    'Anmeldeseite liefert eine Inertia-Seite': (response) => response.body.includes('data-page='),
  })

  const csrfToken = readCsrfToken(jar, loginPageUrl)
  if (!csrfToken) {
    check(loginPage, {
      'CSRF-Cookie ist gesetzt': () => false,
    })
    return false
  }

  const loginResponse = http.post(
    `${baseUrl}/login/demo`,
    { email },
    {
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
        'X-XSRF-TOKEN': csrfToken,
      },
      redirects: 0,
      tags: { endpoint: 'login' },
    },
  )

  const loginOk = check(loginResponse, {
    'Anmeldung antwortet mit HTTP 302': (response) => response.status === 302,
    'Anmeldung leitet ins Anwendungshauptmenü weiter': (response) =>
      isDashboardRedirect(response, baseUrl),
  })

  if (loginOk && hasSessionCookie(jar, baseUrl)) {
    sessionCookieValue = jar.cookiesForURL(baseUrl)[SESSION_COOKIE_NAME][0]
  }

  return pageOk && loginOk
}

/**
 * Liest die Inertia-Komponente aus dem eingebetteten Seitenobjekt.
 *
 * Inertia rendert das Seitenobjekt als JSON in einem Script-Tag und maskiert
 * Schrägstriche in Komponentennamen (beispielsweise "Calendar\/Calendar").
 * Eine reine Textsuche im HTML würde sonst auch shared Props treffen.
 *
 * @param {string} body HTML-Antwort der Anwendung.
 * @returns {string} Komponentenname ohne Maskierung oder ein leerer Text.
 */
function inertiaComponent(body) {
  const match = body.match(/"component"\s*:\s*"([^"]+)"/)
  return match ? match[1].replace(/\\\//g, '/') : ''
}

/**
 * Ruft die geschützte Kalenderansicht mit der angemeldeten Session ab.
 *
 * @param {string} baseUrl Basis-URL der isolierten Testinstanz.
 * @returns {void} Kein Rückgabewert; k6 zeichnet Antworten und Prüfungen auf.
 */
function openCalendar(baseUrl) {
  const calendar = http.get(`${baseUrl}/kalender`, {
    tags: { endpoint: 'calendar' },
  })

  check(calendar, {
    'Kalenderansicht antwortet mit HTTP 200': (response) => response.status === 200,
    'Kalenderansicht ist nicht die Anmeldeseite': (response) =>
      inertiaComponent(response.body) !== 'Auth/Login',
    'Kalenderansicht liefert die Kalenderkomponente': (response) =>
      inertiaComponent(response.body) === 'Calendar/Calendar',
  })
}

/** Führt den fachkritischen Anmelde- und Kalenderablauf aus. */
export default function criticalFlows() {
  const baseUrl = __ENV.BASE_URL || 'http://app:8000'
  const email = __ENV.PERFORMANCE_TEST_EMAIL || 'performance@example.test'

  const jar = http.cookieJar()
  restoreSessionCookie(jar, baseUrl)
  if (!hasSessionCookie(jar, baseUrl)) {
    signIn(baseUrl, email)
  }
  openCalendar(baseUrl)
}

/**
 * Schreibt eine maschinenlesbare Zusammenfassung für den Baseline-Vergleich.
 *
 * @param {import('k6').Summary} data Abgeschlossene Metriken des Laufs.
 * @returns {Record<string, string>} k6-Ausgabepfade und -inhalte.
 */
export function handleSummary(data) {
  return {
    '/results/k6-critical-summary.json': JSON.stringify(data, null, 2),
  }
}
