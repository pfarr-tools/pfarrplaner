/**
 * Resolve the authenticated Axios client exposed by the PfarrplanerAPI mixin.
 *
 * The global Vue declaration types `$api` as the returned Axios instance, while
 * the runtime mixin provides a method that configures that instance and returns
 * it. This helper bridges the declaration and the actual runtime signature
 * without weakening the type of the returned client.
 *
 * @param {import('axios').AxiosInstance} mixinApi The `$api` property of a component.
 * @returns {import('axios').AxiosInstance} The configured API client.
 */
export function resolveApiClient(mixinApi) {
    return /** @type {() => import('axios').AxiosInstance} */ (/** @type {unknown} */ (mixinApi))()
}
