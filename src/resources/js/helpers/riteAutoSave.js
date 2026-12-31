const STORAGE_KEY = 'pfarrplaner'

/**
 * Locally stored draft of a rite form.
 * @typedef {{ data: Record<string, unknown>, updatedAt: string }} RiteDraft
 */

/**
 * Shape of the Pfarrplaner entry in browser storage.
 * @typedef {Object} PfarrplanerStorage
 * @property {Record<string, Record<string, RiteDraft>>} [autosaves] Drafts grouped by rite and id.
 * @property {Record<string, unknown>} [funerals] Legacy drafts of the funeral editor.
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

/**
 * Entfernt alle lokal gespeicherten Riten-Entwürfe beim Sitzungsende.
 *
 * Betroffen sind die Autosaves unter `autosaves` und die historischen
 * Beerdigungsentwürfe unter `funerals`. Andere Einträge des gemeinsamen
 * Browser-Speichers bleiben erhalten, damit kein `Clear-Site-Data`-Header
 * nötig ist, der alle Daten der Origin und damit auch nicht sensible
 * Einstellungen entfernen würde.
 *
 * @returns {void}
 */
export function clearRiteStorageOnLogout() {
    let storage
    try {
        const raw = window.localStorage.getItem(STORAGE_KEY)
        if (!raw) return

        const parsed = JSON.parse(raw)
        if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
            window.localStorage.removeItem(STORAGE_KEY)
            return
        }
        storage = /** @type {PfarrplanerStorage} */ (parsed)
    } catch {
        // Beschädigte Speicherdaten dürfen nach der Abmeldung nicht zurückbleiben.
        window.localStorage.removeItem(STORAGE_KEY)
        return
    }

    delete storage.autosaves
    delete storage.funerals

    if (Object.keys(storage).length === 0) {
        window.localStorage.removeItem(STORAGE_KEY)
        return
    }

    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(storage))
}

/**
 * Erkennt, ob eine Navigation den Logout-Endpunkt aufruft.
 *
 * @param {string|URL} url Zieladresse der Navigation.
 * @returns {boolean} True, wenn die Adresse auf `/logout` zeigt.
 */
export function isLogoutUrl(url) {
    try {
        const path = new URL(String(url), window.location.origin).pathname
        return path === '/logout' || path.endsWith('/logout')
    } catch {
        return false
    }
}

/**
 * Baut die Nutzlast für einen Autosave-Aufruf mit optionalem Konfliktzeitpunkt.
 *
 * @param {string} snapshot Serialisierte Formulardaten.
 * @param {string|null|undefined} baseUpdatedAt Bekannter Serverstand.
 * @returns {Record<string, unknown>} Autosave-Nutzdaten.
 */
export function buildRiteAutosavePayload(snapshot, baseUpdatedAt) {
    const data = JSON.parse(snapshot)
    const payload = { ...data, _autosave: true }
    if (typeof baseUpdatedAt === 'string' && baseUpdatedAt !== '') {
        payload._base_updated_at = baseUpdatedAt
    }

    return payload
}

/**
 * Erkennt einen Konflikt bei optimistischem Autosave.
 *
 * @param {unknown} error Aufgetretener Fehler.
 * @returns {boolean} True bei HTTP 409.
 */
export function isRiteAutosaveConflict(error) {
    const response = /** @type {{ response?: { status?: unknown } }} */ (error || {}).response
    return Number(response?.status) === 409
}

/**
 * Übernimmt den neuen Serverstand aus einer Autosave-Antwort.
 *
 * @param {unknown} response Axios-Antwort.
 * @param {string|null|undefined} previous Bisheriger Serverstand.
 * @returns {string|null} Aktualisierter Serverstand.
 */
export function updateRiteBaseTimestamp(response, previous) {
    const data = /** @type {{ data?: { updated_at?: unknown } }} */ (response || {}).data
    return typeof data?.updated_at === 'string' && data.updated_at !== ''
        ? data.updated_at
        : typeof previous === 'string'
          ? previous
          : null
}
