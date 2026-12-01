import http from 'k6/http'
import { check } from 'k6'
import { assertAnonymousIsRejected, assertTenantIsolation, healthCheck } from './common.js'

// Die bewusst anonyme Anfrage muss 401 liefern; k6 darf sie daher nicht als
// fehlgeschlagenen HTTP-Request zählen. Alle übrigen Antworten bleiben strikt.
http.setResponseCallback(http.expectedStatuses({ min: 200, max: 399 }, 401))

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

  check(
    {},
    {
      'both seeded bearer tokens are available': () => Boolean(tokenA && tokenB && cityA && cityB),
    },
  )

  healthCheck()
  assertTenantIsolation('benutzer-a', tokenA, cityA, cityB)
  assertTenantIsolation('benutzer-b', tokenB, cityB, cityA)

  const rounds = Number(__ENV.OCTANE_ISOLATION_ROUNDS || 8)
  for (let round = 0; round < rounds; round++) {
    const useFirstUser = round % 2 === 0
    assertTenantIsolation(
      `wechsel-${round + 1}`,
      useFirstUser ? tokenA : tokenB,
      useFirstUser ? cityA : cityB,
      useFirstUser ? cityB : cityA,
    )
  }

  assertAnonymousIsRejected()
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
