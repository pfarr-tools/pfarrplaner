import http from 'k6/http'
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
