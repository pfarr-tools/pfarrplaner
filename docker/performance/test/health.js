import http from 'k6/http'
import { check } from 'k6'

/**
 * Holds a small, constant load against the public application health endpoint.
 *
 * @returns {import('k6').Options} Load profile and performance thresholds.
 */
export const options = {
  vus: Number(__ENV.PERFORMANCE_VUS || 5),
  duration: __ENV.PERFORMANCE_DURATION || '2m',
  thresholds: {
    http_req_duration: ['p(95)<500'],
    http_req_failed: ['rate<0.01'],
    checks: ['rate>0.99'],
  },
}

/**
 * Requests the health route and verifies that the application and database respond.
 *
 * @returns {void} No value; k6 records request and check metrics.
 */
export default function healthCheck() {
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
 * Writes a machine-readable k6 summary to the mounted artifact directory.
 *
 * @param {import('k6').Summary} data Completed test metrics.
 * @returns {Record<string, string>} k6 output paths and content.
 */
export function handleSummary(data) {
  return {
    '/results/k6-summary.json': JSON.stringify(data, null, 2),
  }
}
