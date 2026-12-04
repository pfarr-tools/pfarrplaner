/**
 * @typedef {Object} ResumableSession
 * @property {string} session Identifier of the resumable upload session.
 * @property {number[]} [received] Indices of chunks already stored on the server.
 *
 * @typedef {Object} ResumableUploadOptions
 * @property {number} chunkSize Size of a single chunk in bytes.
 * @property {string} [session] Session to resume, if one exists.
 * @property {(session: string) => Promise<ResumableSession>} status Load an existing session.
 * @property {(metadata: {filename: string, mime_type: string, size: number, total_chunks: number}) => Promise<ResumableSession>} start Create a new session.
 * @property {(session: string) => void} [onSession] Called with the active session id.
 * @property {(progress: number) => void} [onProgress] Called with the percent complete.
 * @property {(index: number, received: number[]) => void} [onChunk] Called after a chunk is stored.
 * @property {(blob: Blob) => Promise<string|null>} [checksum] Compute a chunk checksum.
 * @property {(session: string, index: number, blob: Blob, checksum: string|null) => Promise<unknown>} sendChunk Store a single chunk.
 * @property {(session: string) => Promise<unknown>} complete Finalize the upload.
 */

/**
 * Upload a file in resumable chunks.
 *
 * @param {File} file The file to upload.
 * @param {ResumableUploadOptions} options Upload callbacks and chunk size.
 * @returns {Promise<unknown>} The completed upload response.
 */
export async function uploadFileInChunks(file, options) {
    const chunkSize = options.chunkSize
    const totalChunks = Math.ceil(file.size / chunkSize)
    const started = options.session
        ? await options.status(options.session)
        : await options.start({
              filename: file.name,
              mime_type: file.type,
              size: file.size,
              total_chunks: totalChunks,
          })
    const session = started.session
    options.onSession?.(session)
    const received = new Set(started.received || [])
    let completed = received.size
    options.onProgress?.(Math.round((completed / totalChunks) * 100))

    for (let index = 0; index < totalChunks; index++) {
        if (received.has(index)) continue
        const blob = file.slice(index * chunkSize, Math.min(file.size, (index + 1) * chunkSize))
        let attempt = 0
        while (true) {
            try {
                const checksum = options.checksum ? await options.checksum(blob) : null
                await options.sendChunk(session, index, blob, checksum)
                break
            } catch (error) {
                attempt++
                if (attempt >= 3) throw error
            }
        }
        completed++
        received.add(index)
        options.onChunk?.(index, [...received])
        options.onProgress?.(Math.round((completed / totalChunks) * 100))
    }

    return options.complete(session)
}
