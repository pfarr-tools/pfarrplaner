import http from 'k6/http'
import { check } from 'k6'

/**
 * Exceeds the configured max-requests limit to trigger an internal worker recycle.
 *
 * @returns {import('k6').Options} Burst length from the test configuration.
 */
export const options = {
  vus: 1,
  iterations: Number(__ENV.OCTANE_RESTART_REQUESTS || 40),
  thresholds: {
    http_req_failed: ['rate==0'],
    checks: ['rate==1'],
  },
}

/**
 * Sends one health request per iteration of the restart burst.
 *
 * @returns {void} No value; k6 records request and check metrics.
 */
export default function restartBurst() {
  const response = http.get(`${__ENV.BASE_URL}/api/health`, {
    tags: { endpoint: 'health', phase: 'restart' },
  })

  check(response, {
    'Health-Anfrage im Neustart-Burst antwortet 200': (result) => result.status === 200,
  })
}

/**
 * Writes a machine-readable restart-burst summary to the results folder.
 *
 * @param {import('k6').Summary} data Completed test metrics.
 * @returns {Record<string, string>} k6 output paths and content.
 */
export function handleSummary(data) {
  return {
    '/results/restart-summary.json': JSON.stringify(data, null, 2),
  }
}
