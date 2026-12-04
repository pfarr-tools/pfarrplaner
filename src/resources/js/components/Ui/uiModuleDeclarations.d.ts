/**
 * Ambient declarations for untyped side-effect imports and legacy dependencies
 * used by the Ui components.
 */

/** Theme stylesheet shipped by the multiselect package. */
declare module '@vueform/multiselect/themes/default.css'

/** Stylesheet shipped by the cropper package. */
declare module 'vue-advanced-cropper/dist/style.css'

/** Avatar component provided by the legacy vue3-avatar package. */
declare module 'vue3-avatar' {
    import type { DefineComponent } from 'vue'

    /** Props supported by the avatar component. */
    interface AvatarProps {
        /** Name used to derive the displayed initials. */
        name?: string
        /** Optional image URL shown instead of the initials. */
        imageSrc?: string
        /** Rendered size in pixels. */
        size?: number
        /** Foreground colour of the initials. */
        color?: string
        /** Background colour of the initials. */
        backgroundColor?: string
    }

    export const Avatar: DefineComponent<AvatarProps>
    export const AvatarGroup: DefineComponent<AvatarProps>
    export default Avatar
}
