import { sleep } from 'k6'
import { assertTenantIsolation } from './common.js'

/**
 * Repeats authenticated requests so the host can measure worker growth.
 *
 * @returns {import('k6').Options} Iteration count from the test configuration.
 */
export const options = {
  vus: 1,
  iterations: Number(__ENV.OCTANE_MEMORY_REQUESTS || 120),
  thresholds: {
    checks: ['rate==1'],
    http_req_failed: ['rate==0'],
  },
}

/**
 * Alternates both users to combine memory pressure with isolation checks.
 *
 * @returns {void} No value; k6 records request and check metrics.
 */
export default function memoryRequests() {
  const tokenA = __ENV.OCTANE_TOKEN_A
  const tokenB = __ENV.OCTANE_TOKEN_B
  const cityA = __ENV.OCTANE_CITY_A_NAME
  const cityB = __ENV.OCTANE_CITY_B_NAME
  const useFirstUser = __ITER % 2 === 0

  assertTenantIsolation(
    `speicher-${__ITER + 1}`,
    useFirstUser ? tokenA : tokenB,
    useFirstUser ? cityA : cityB,
    useFirstUser ? cityB : cityA,
  )
  // Gleichmäßiges Tempo liefert dem Host ausreichend docker-stats-Stichproben.
  sleep(0.25)
}

/**
 * Writes a machine-readable memory-phase summary to the results folder.
 *
 * @param {import('k6').Summary} data Completed test metrics.
 * @returns {Record<string, string>} k6 output paths and content.
 */
export function handleSummary(data) {
  return {
    '/results/memory-k6-summary.json': JSON.stringify(data, null, 2),
  }
}
