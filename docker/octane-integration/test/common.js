import http from 'k6/http'
import encoding from 'k6/encoding'
import { check } from 'k6'

/**
 * Builds the city endpoint URL of the isolated Octane test instance.
 *
 * @returns {string} Fully qualified URL of the authenticated city index.
 */
export function citiesUrl() {
  return `${__ENV.BASE_URL}/api/kirchengemeinden`
}

/**
 * Builds the bearer headers for one of the seeded test users.
 *
 * @param {string} token Sanctum token of the seeded user.
 * @returns {Record<string, string>} Authorization headers for k6.
 */
export function bearerHeaders(token) {
  return { Authorization: `Bearer ${token}` }
}

/**
 * Builds HTTP Basic headers for CalDAV using e-mail and personal token.
 *
 * @param {string} email Official calendar account e-mail address.
 * @param {string} token Personal Sanctum token.
 * @param {Record<string, string>} [extraHeaders] Additional request headers.
 * @returns {Record<string, string>} Authorization and optional extra headers.
 */
export function caldavHeaders(email, token, extraHeaders = {}) {
  return {
    ...extraHeaders,
    Authorization: `Basic ${encoding.b64encode(`${email}:${token}`)}`,
  }
}

/**
 * Checks whether a response contains a named header case-insensitively.
 *
 * @param {import('k6/http').Response} response k6 HTTP response.
 * @param {string} name Lower-case header name.
 * @returns {boolean} True when the header exists.
 */
function hasHeader(response, name) {
  return Object.keys(response.headers).some((header) => header.toLowerCase() === name)
}

/**
 * Verifies positive CalDAV discovery and a full sync fetch for one account.
 *
 * @param {string} label Phase label used in check names and tags.
 * @param {string} email Official calendar account e-mail address.
 * @param {string} token Personal Sanctum token.
 * @param {string} calendarPath Own calendar collection path.
 * @param {string} itemPath Own calendar object path.
 * @param {string} ownItemUri Own object basename expected in sync reports.
 * @param {string} foreignItemUri Foreign object basename that must stay hidden.
 * @param {string} foreignCalendarPath Foreign calendar path that must stay inaccessible.
 * @returns {void} No value; k6 records request and check metrics.
 */
export function assertCalDavSync(
  label,
  email,
  token,
  calendarPath,
  itemPath,
  ownItemUri,
  foreignItemUri,
  foreignCalendarPath,
) {
  const baseUrl = __ENV.BASE_URL
  const propfindBody =
    '<?xml version="1.0" encoding="utf-8"?>' +
    '<d:propfind xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">' +
    '<d:prop><d:current-user-principal/><c:calendar-home-set/><d:displayname/></d:prop>' +
    '</d:propfind>'
  const rootResponse = http.request('PROPFIND', `${baseUrl}/dav/`, propfindBody, {
    headers: caldavHeaders(email, token, {
      Depth: '0',
      'Content-Type': 'application/xml; charset=utf-8',
    }),
    tags: { endpoint: 'caldav-root', phase: label },
  })
  check(rootResponse, {
    [`${label}: PROPFIND /dav/ liefert 207`]: (result) => result.status === 207,
    [`${label}: PROPFIND /dav/ liefert DAV-XML`]: (result) =>
      (result.headers['Content-Type'] || result.headers['content-type'] || '').includes(
        'application/xml',
      ),
    [`${label}: PROPFIND /dav/ enthält keinen DAV-Fehler`]: (result) =>
      !String(result.body || '').includes('<d:error'),
    [`${label}: DAV-Antwort setzt kein Session-Cookie`]: (result) =>
      !hasHeader(result, 'set-cookie'),
  })

  const calendarResponse = http.request('PROPFIND', `${baseUrl}${calendarPath}`, propfindBody, {
    headers: caldavHeaders(email, token, {
      Depth: '0',
      'Content-Type': 'application/xml; charset=utf-8',
    }),
    tags: { endpoint: 'caldav-calendar', phase: label },
  })
  check(calendarResponse, {
    [`${label}: Kalender-PROPFIND liefert 207`]: (result) => result.status === 207,
    [`${label}: Kalender-PROPFIND nennt eigenen Pfad`]: (result) =>
      String(result.body || '').includes(calendarPath),
    [`${label}: Kalender-PROPFIND enthält keinen DAV-Fehler`]: (result) =>
      !String(result.body || '').includes('<d:error'),
  })

  const reportBody =
    '<?xml version="1.0" encoding="utf-8"?>' +
    '<c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">' +
    '<d:prop><d:getetag/><c:calendar-data/></d:prop>' +
    '<c:filter><c:comp-filter name="VCALENDAR"/></c:filter>' +
    '</c:calendar-query>'
  const reportResponse = http.request('REPORT', `${baseUrl}${calendarPath}`, reportBody, {
    headers: caldavHeaders(email, token, {
      Depth: '1',
      'Content-Type': 'application/xml; charset=utf-8',
    }),
    tags: { endpoint: 'caldav-report', phase: label },
  })
  const reportText = String(reportResponse.body || '')
  check(reportResponse, {
    [`${label}: calendar-query liefert 207`]: (result) => result.status === 207,
    [`${label}: calendar-query enthält eigenen Termin`]: () => reportText.includes(ownItemUri),
    [`${label}: calendar-query enthält keinen fremden Termin`]: () =>
      !reportText.includes(foreignItemUri),
    [`${label}: calendar-query enthält keinen DAV-Fehler`]: () => !reportText.includes('<d:error'),
    [`${label}: calendar-query liefert iCalendar-Daten`]: () =>
      reportText.includes('BEGIN:VCALENDAR'),
  })

  const itemResponse = http.get(`${baseUrl}${itemPath}`, {
    headers: caldavHeaders(email, token),
    tags: { endpoint: 'caldav-item', phase: label },
  })
  const itemText = String(itemResponse.body || '')
  check(itemResponse, {
    [`${label}: Termin-GET liefert 200`]: (result) => result.status === 200,
    [`${label}: Termin-GET liefert text/calendar`]: (result) =>
      (result.headers['Content-Type'] || result.headers['content-type'] || '').includes(
        'text/calendar',
      ),
    [`${label}: Termin-GET liefert iCalendar`]: () =>
      itemText.includes('BEGIN:VCALENDAR') && itemText.includes('BEGIN:VEVENT'),
  })

  const foreignResponse = http.request(
    'PROPFIND',
    `${baseUrl}${foreignCalendarPath}`,
    propfindBody,
    {
      headers: caldavHeaders(email, token, {
        Depth: '0',
        'Content-Type': 'application/xml; charset=utf-8',
      }),
      tags: { endpoint: 'caldav-foreign', phase: label },
    },
  )
  check(foreignResponse, {
    [`${label}: fremder Kalender liefert 403 oder 404`]: (result) =>
      result.status === 403 || result.status === 404,
    [`${label}: fremder Kalender verrät keine Kalenderdaten`]: (result) =>
      !String(result.body || '').includes('BEGIN:VCALENDAR'),
  })
}

/**
 * Verifies missing and invalid CalDAV credentials receive Basic challenges.
 *
 * @returns {void} No value; k6 records check metrics.
 */
export function assertCalDavAuthenticationRejected() {
  const baseUrl = __ENV.BASE_URL
  const anonymous = http.request('PROPFIND', `${baseUrl}/dav/`, '', {
    headers: { Depth: '0' },
    tags: { endpoint: 'caldav-anonymous' },
  })
  const invalid = http.request('PROPFIND', `${baseUrl}/dav/`, '', {
    headers: caldavHeaders('nobody@example.invalid', 'invalid-token', { Depth: '0' }),
    tags: { endpoint: 'caldav-invalid' },
  })

  check(anonymous, {
    'anonyme CalDAV-Anfrage liefert 401': (result) => result.status === 401,
    'anonyme CalDAV-Anfrage liefert Basic-Challenge': (result) =>
      String(
        result.headers['Www-Authenticate'] || result.headers['www-authenticate'] || '',
      ).includes('Basic realm="Pfarrplaner DAV"'),
    'anonyme CalDAV-Antwort setzt kein Session-Cookie': (result) =>
      !hasHeader(result, 'set-cookie'),
  })
  check(invalid, {
    'ungültiges CalDAV-Token liefert 401': (result) => result.status === 401,
  })
}

/**
 * Verifies that the health endpoint and the isolated database respond.
 *
 * @returns {void} No value; k6 records the check metrics.
 */
export function healthCheck() {
  const response = http.get(`${__ENV.BASE_URL}/api/health`, {
    tags: { endpoint: 'health' },
  })

  let payload = {}
  try {
    payload = response.json()
  } catch {
    payload = {}
  }

  check(response, {
    'health endpoint responds with HTTP 200': (result) => result.status === 200,
    'application reports healthy status': () => payload.status === 'ok',
    'database connection is healthy': () => payload.db === 'connected',
  })
}

/**
 * Requests the city index as one user and verifies tenant separation.
 *
 * @param {string} label Phase label used in check names and metrics.
 * @param {string} token Sanctum token of the authenticated user.
 * @param {string} ownCity Name of the city the user may see.
 * @param {string} foreignCity Name of the city the user must not see.
 * @returns {void} No value; k6 records the check metrics.
 */
export function assertTenantIsolation(label, token, ownCity, foreignCity) {
  const response = http.get(citiesUrl(), {
    headers: bearerHeaders(token),
    tags: { endpoint: 'cities', phase: label },
  })

  let cities = []
  try {
    cities = response.json()
  } catch {
    cities = []
  }

  const names = Array.isArray(cities) ? cities.map((city) => (city && city.name) || '') : []

  check(response, {
    [`${label}: HTTP 200`]: (result) => result.status === 200,
    [`${label}: eigene Gemeinde sichtbar`]: () => names.includes(ownCity),
    [`${label}: fremde Gemeinde nicht sichtbar`]: () => !names.includes(foreignCity),
  })
}

/**
 * Verifies that a request without credentials cannot reuse prior auth state.
 *
 * @returns {void} No value; k6 records the check metrics.
 */
export function assertAnonymousIsRejected() {
  const response = http.get(citiesUrl(), {
    headers: { Accept: 'application/json' },
    tags: { endpoint: 'cities', phase: 'anonymous' },
  })

  check(response, {
    'anonyme Anfrage nach authentifizierten Requests ist 401': (result) => result.status === 401,
  })
}
