const STORAGE_KEY = 'pfarrplaner'

/**
 * Locally stored draft of a rite form.
 * @typedef {{ data: Record<string, unknown>, updatedAt: string }} RiteDraft
 */

/**
 * Shape of the Pfarrplaner entry in browser storage.
 * @typedef {Object} PfarrplanerStorage
 * @property {Record<string, Record<string, RiteDraft>>} [autosaves] Drafts grouped by rite and id.
 */

/**
 * Reads the shared browser storage object without failing on stale JSON.
 *
 * @returns {PfarrplanerStorage} Stored Pfarrplaner browser data.
 */
function readStorage() {
    try {
        const raw = window.localStorage.getItem(STORAGE_KEY)
        if (!raw) return {}

        const parsed = JSON.parse(raw)
        if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return {}

        return /** @type {PfarrplanerStorage} */ (parsed)
    } catch {
        return {}
    }
}

/**
 * Returns an unsynchronized draft for a rite.
 *
 * @param {string} rite Rite type.
 * @param {number|string} id Rite identifier.
 * @returns {RiteDraft|null} Draft record or null.
 */
export function getRiteDraft(rite, id) {
    return readStorage().autosaves?.[rite]?.[id] || null
}

/**
 * Stores a local draft before attempting a server synchronization.
 *
 * @param {string} rite Rite type.
 * @param {number|string} id Rite identifier.
 * @param {Record<string, unknown>} data Rite form data.
 * @returns {string} Serialized snapshot used to avoid clearing newer edits.
 */
export function saveRiteDraft(rite, id, data) {
    const storage = readStorage()
    const autosaves = storage.autosaves ?? {}
    storage.autosaves = autosaves
    const draftsByRite = autosaves[rite] ?? {}
    autosaves[rite] = draftsByRite
    draftsByRite[id] = { data, updatedAt: new Date().toISOString() }
    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(storage))

    return JSON.stringify(data)
}

/**
 * Deletes a draft only if it still matches the server-saved snapshot.
 *
 * @param {string} rite Rite type.
 * @param {number|string} id Rite identifier.
 * @param {string} snapshot Serialized saved form data.
 * @returns {boolean} Whether the matching draft was deleted.
 */
export function clearRiteDraft(rite, id, snapshot) {
    const storage = readStorage()
    const autosaves = storage.autosaves
    const draftsByRite = autosaves?.[rite]
    const draft = draftsByRite?.[id]
    if (!autosaves || !draftsByRite || !draft || JSON.stringify(draft.data) !== snapshot) {
        return false
    }

    delete draftsByRite[id]
    if (Object.keys(draftsByRite).length === 0) delete autosaves[rite]
    if (Object.keys(autosaves).length === 0) delete storage.autosaves
    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(storage))

    return true
}
