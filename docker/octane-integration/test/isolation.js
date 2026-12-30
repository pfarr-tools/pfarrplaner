import http from 'k6/http'
import { check } from 'k6'
import {
  assertAnonymousIsRejected,
  assertCalDavAuthenticationRejected,
  assertCalDavSync,
  assertTenantIsolation,
  healthCheck,
} from './common.js'

// Bewusst negative Anfragen müssen 401/403/404 liefern; k6 darf sie daher
// nicht als fehlgeschlagenen HTTP-Request zählen. Alle übrigen Antworten
// bleiben strikt.
http.setResponseCallback(http.expectedStatuses({ min: 200, max: 399 }, 401, 403, 404))

/**
 * Runs a single deterministic isolation sequence against the live worker.
 *
 * @returns {import('k6').Options} Load profile and strict isolation thresholds.
 */
export const options = {
  vus: 1,
  iterations: 1,
  thresholds: {
    checks: ['rate==1'],
    http_req_failed: ['rate==0'],
  },
}

/**
 * Sends alternating requests for both users and verifies tenant boundaries.
 *
 * @returns {void} No value; k6 records request and check metrics.
 */
export default function isolationChecks() {
  const tokenA = __ENV.OCTANE_TOKEN_A
  const tokenB = __ENV.OCTANE_TOKEN_B
  const cityA = __ENV.OCTANE_CITY_A_NAME
  const cityB = __ENV.OCTANE_CITY_B_NAME
  const emailA = __ENV.OCTANE_EMAIL_A
  const emailB = __ENV.OCTANE_EMAIL_B
  const calendarPathA = __ENV.OCTANE_CALENDAR_PATH_A
  const calendarPathB = __ENV.OCTANE_CALENDAR_PATH_B
  const itemPathA = __ENV.OCTANE_CALENDAR_ITEM_PATH_A
  const itemPathB = __ENV.OCTANE_CALENDAR_ITEM_PATH_B
  const itemUriA = __ENV.OCTANE_CALENDAR_ITEM_URI_A
  const itemUriB = __ENV.OCTANE_CALENDAR_ITEM_URI_B

  check(
    {},
    {
      'both seeded bearer tokens are available': () => Boolean(tokenA && tokenB && cityA && cityB),
      'both seeded CalDAV accounts are available': () =>
        Boolean(emailA && emailB && calendarPathA && calendarPathB && itemPathA && itemPathB),
    },
  )

  healthCheck()
  assertTenantIsolation('benutzer-a', tokenA, cityA, cityB)
  assertTenantIsolation('benutzer-b', tokenB, cityB, cityA)
  assertCalDavSync(
    'caldav-benutzer-a',
    emailA,
    tokenA,
    calendarPathA,
    itemPathA,
    itemUriA,
    itemUriB,
    calendarPathB,
  )
  assertCalDavSync(
    'caldav-benutzer-b',
    emailB,
    tokenB,
    calendarPathB,
    itemPathB,
    itemUriB,
    itemUriA,
    calendarPathA,
  )

  const rounds = Number(__ENV.OCTANE_ISOLATION_ROUNDS || 8)
  for (let round = 0; round < rounds; round++) {
    const useFirstUser = round % 2 === 0
    const label = `wechsel-${round + 1}`
    assertTenantIsolation(
      label,
      useFirstUser ? tokenA : tokenB,
      useFirstUser ? cityA : cityB,
      useFirstUser ? cityB : cityA,
    )
    assertCalDavSync(
      `caldav-${label}`,
      useFirstUser ? emailA : emailB,
      useFirstUser ? tokenA : tokenB,
      useFirstUser ? calendarPathA : calendarPathB,
      useFirstUser ? itemPathA : itemPathB,
      useFirstUser ? itemUriA : itemUriB,
      useFirstUser ? itemUriB : itemUriA,
      useFirstUser ? calendarPathB : calendarPathA,
    )
  }

  assertAnonymousIsRejected()
  assertCalDavAuthenticationRejected()
}

/**
 * Writes a machine-readable isolation summary to the mounted results folder.
 *
 * @param {import('k6').Summary} data Completed test metrics.
 * @returns {Record<string, string>} k6 output paths and content.
 */
export function handleSummary(data) {
  const name = __ENV.OCTANE_SUMMARY_NAME || 'isolation-summary.json'
  return {
    [`/results/${name}`]: JSON.stringify(data, null, 2),
  }
}
