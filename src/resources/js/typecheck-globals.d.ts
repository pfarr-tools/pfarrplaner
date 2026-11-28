import type { AxiosInstance, AxiosStatic } from 'axios'
import type dayjs from 'dayjs'

declare global {
    /**
     * Global Laravel route helper provided by Ziggy's @routes Blade directive.
     *
     * @param name Name of the named route.
     * @param parameters Route parameters or query values.
     * @param absolute Whether an absolute URL should be returned.
     * @returns Resolved route URL.
     */
    function route(
        name: string,
        parameters?: Record<string, unknown> | readonly unknown[],
        absolute?: boolean,
    ): string

    /** Legacy dayjs alias exposed for templates and legacy components. */
    const moment: typeof dayjs

    interface Window {
        route: typeof route
        moment: typeof dayjs
        dayjs: typeof dayjs
        axios: AxiosStatic
        api: AxiosInstance
        $: import('jquery').JQueryStatic
        jQuery: import('jquery').JQueryStatic
        Vue: unknown
        Popper: unknown
    }
}

declare module 'vue' {
    interface ComponentCustomProperties {
        route: typeof globalThis.route
        moment: typeof globalThis.dayjs
        $api: AxiosInstance
        $settings: Record<string, unknown>
    }
}

export {}
