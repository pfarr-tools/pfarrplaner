/** An attachment record returned by the attachments API. */
export interface AttachmentRecord {
    /** Identifier of the attachment. */
    id?: number | string
    /** Editable title of the attachment. */
    title: string
    /** Stored path of the attachment file. */
    file?: string
    /** Icon class used when no preview is available. */
    icon?: string
    /** File extension. */
    extension?: string
    /** File size in bytes. */
    size?: number | string | null
    /** MIME type of the file. */
    mimeType?: string
    /** Whether a downloadable file exists. */
    hasFile?: boolean
    /** Error message of a failed upload. */
    errorMessage?: string
    /** Additional API fields are preserved as-is. */
    [key: string]: string | number | boolean | null | undefined
}

/** A generated attachment that has no stored file. */
export interface AutoAttachmentRecord {
    /** Key identifying the generated attachment. */
    key?: string
    /** Icon class used for rendering. */
    icon?: string
    /** Displayed title. */
    title?: string
    /** File extension. */
    extension?: string
    /** Displayed file size. */
    size?: number | string
    /** Additional legacy fields are preserved as-is. */
    [key: string]: unknown
}
