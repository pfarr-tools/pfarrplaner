/** Type declaration for the slug helper used to derive advertising image cuts. */
declare module '@pfarr.tools/slug' {
    /**
     * Convert a display name into a URL-safe slug key.
     *
     * @param value Display name to convert.
     * @returns Slugified key.
     */
    export default function slug(value: string): string
}
