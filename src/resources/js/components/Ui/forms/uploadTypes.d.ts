/** Transformations applied to an image before an upload variant is rendered. */
export interface ImageTransform {
    /** Horizontal offset of the image in pixels. */
    offsetX: number
    /** Vertical offset of the image in pixels. */
    offsetY: number
    /** Zoom factor of the image. */
    zoom: number
    /** Rotation in degrees, normalized to the range -180 to 180. */
    rotation: number
    /** Whether the image is mirrored horizontally. */
    flipX: boolean
    /** Whether the image is mirrored vertically. */
    flipY: boolean
}

/** Configured crop target of an attachment. */
export interface UploadPreset {
    /** Identifier used as the cut parameter of the upload request. */
    cut: string
    /** Human readable name of the target. */
    title: string
    /** Target width in pixels. */
    width: number
    /** Target height in pixels. */
    height: number
}

/** Rendered editor output that becomes one queue item. */
export interface EditorVariant {
    /** Rendered local file. */
    file: File
    /** Transform of the rendered variant. */
    transform: ImageTransform
    /** Crop target of the variant, or null for a free crop. */
    preset: UploadPreset | null
}

/** Status of a queue item during editing and uploading. */
export type UploadStatus = 'ready' | 'editing' | 'uploading' | 'done' | 'error'

/** A local file prepared for upload. */
export interface UploadItem {
    /** Client-side identifier of the queue item. */
    id: string
    /** Identifier shared by all variants of the same source file. */
    sourceId: string
    /** Original file selected by the user. */
    sourceFile: File
    /** File currently queued for upload. */
    file: File
    /** Editable title of the attachment. */
    title: string
    /** Object URL of the preview, or null for non-images. */
    previewUrl: string | null
    /** Current upload status. */
    status: UploadStatus
    /** Upload progress in percent. */
    progress: number
    /** Error message of a failed upload, or null. */
    error: string | null
    /** Cut identifier of the selected target, or null. */
    cut: string | null
    /** Selected crop target, or null. */
    preset: UploadPreset | null
    /** Applied image transform, or null for non-images. */
    transform: ImageTransform | null
    /** Session identifier of a resumable upload. */
    uploadSession?: string
    /** Chunk indices already accepted by the server. */
    uploadReceived?: number[]
}

/** Metadata accepted when creating or duplicating a queue item. */
export interface UploadItemMetadata extends Partial<UploadItem> {
    /** Optional explicit identifier; a generated one is used when omitted. */
    id?: string
}
