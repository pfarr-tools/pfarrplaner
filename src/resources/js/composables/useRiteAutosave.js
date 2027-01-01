import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import {
    buildRiteAutosavePayload,
    clearRiteDraft,
    getRiteDraft,
    isRiteAutosaveConflict,
    saveRiteDraft,
    updateRiteBaseTimestamp,
} from '../helpers/riteAutoSave'

/**
 * @typedef {import('../helpers/riteAutoSave').RiteDraft} RiteEditorDraft
 */

/**
 * @typedef {Object} RiteAutosaveOptions
 * @property {string} rite Schlüssel der Ritenart im Browser-Speicher.
 * @property {string} updateRoute Name der Laravel-Aktualisierungsroute.
 * @property {{ id: number|string, data: () => Record<string, unknown>, clearErrors: () => void }} form Reaktives Inertia-Formular.
 * @property {string|null} initialUpdatedAt Bekannter Serverstand beim Laden.
 * @property {() => string} getSnapshot Liefert den aktuellen, serialisierten Formularstand.
 * @property {(draft: Record<string, unknown>) => void} applyDraft Übernimmt einen gespeicherten Entwurf ins Formular.
 */

/**
 * Kapselt Offline-Entwurf, Autosave und Konfliktbehandlung für Riten-Editoren.
 *
 * @param {RiteAutosaveOptions} options Optionen des jeweiligen Editors.
 * @returns {{
 *   autoSaveDraft: import('vue').Ref<RiteEditorDraft|null>,
 *   autoSaveDraftHandled: import('vue').Ref<boolean>,
 *   autoSaveStatus: import('vue').Ref<string>,
 *   hasUnsavedChanges: import('vue').Ref<boolean>,
 *   queueAutoSave: (snapshot: string) => void,
 *   syncAutoSave: (snapshot: string) => Promise<void>,
 *   retryAutoSave: () => void,
 *   restoreAutoSaveDraft: () => void,
 *   discardAutoSaveDraft: () => void
 * }} Reaktiver Autosave-Zustand und seine Aktionen.
 */
export function useRiteAutosave({
    rite,
    updateRoute,
    form,
    initialUpdatedAt,
    getSnapshot,
    applyDraft,
}) {
    const initialDraft = /** @type {RiteEditorDraft|null} */ (getRiteDraft(rite, form.id))
    const autoSaveDraft = ref(initialDraft)
    const autoSaveDraftHandled = ref(!initialDraft)
    const autoSaveStatus = ref('')
    const baseUpdatedAt = ref(initialUpdatedAt)
    const autoSaveTimer = ref(/** @type {number|null} */ (null))
    const autoSavePending = ref(false)
    const autoSaveQueued = ref(false)
    const hasUnsavedChanges = ref(false)

    /**
     * Speichert einen Formular-Snapshot lokal als Entwurf.
     *
     * @param {string} snapshot Serialisierte Formulardaten.
     * @returns {void}
     */
    function persistAutoSaveDraft(snapshot) {
        const data = /** @type {Record<string, unknown>} */ (JSON.parse(snapshot))
        saveRiteDraft(rite, form.id, data)
        autoSaveDraft.value = {
            data,
            updatedAt: new Date().toISOString(),
        }
    }

    /**
     * Veranlasst das entprellte Speichern eines Formular-Snapshots.
     *
     * @param {string} snapshot Serialisierte Formulardaten.
     * @returns {void}
     */
    function queueAutoSave(snapshot) {
        if (!autoSaveDraftHandled.value) return
        hasUnsavedChanges.value = true
        persistAutoSaveDraft(snapshot)
        if (!window.navigator.onLine) {
            autoSaveStatus.value =
                'Änderungen sind auf diesem Gerät gesichert und werden bei Verbindung synchronisiert.'
            return
        }
        autoSaveStatus.value = 'Änderungen werden gespeichert …'
        if (autoSaveTimer.value !== null) window.clearTimeout(autoSaveTimer.value)
        autoSaveTimer.value = window.setTimeout(() => void syncAutoSave(snapshot), 1000)
    }

    /**
     * Synchronisiert einen Formular-Snapshot mit dem Server.
     *
     * @param {string} snapshot Serialisierte Formulardaten.
     * @returns {Promise<void>}
     */
    async function syncAutoSave(snapshot) {
        if (autoSavePending.value) {
            autoSaveQueued.value = true
            return
        }
        autoSavePending.value = true
        try {
            const response = await window.axios.patch(
                window.route(updateRoute, { modelId: form.id }),
                buildRiteAutosavePayload(snapshot, baseUpdatedAt.value),
                { timeout: 10000 },
            )
            baseUpdatedAt.value = updateRiteBaseTimestamp(response, baseUpdatedAt.value)
            if (clearRiteDraft(rite, form.id, snapshot)) {
                autoSaveDraft.value = null
                hasUnsavedChanges.value = false
                autoSaveStatus.value = 'Alle Änderungen gespeichert.'
            }
        } catch (error) {
            autoSaveStatus.value = isRiteAutosaveConflict(error)
                ? 'Konflikt: Der Datensatz wurde zwischenzeitlich geändert. Der lokale Entwurf bleibt erhalten.'
                : 'Änderungen sind auf diesem Gerät gesichert; Synchronisierung fehlgeschlagen.'
            const requestError = /** @type {{ response?: unknown }} */ (error)
            if (!requestError.response && window.navigator.onLine) {
                autoSaveTimer.value = window.setTimeout(
                    () => void syncAutoSave(getSnapshot()),
                    5000,
                )
            }
        } finally {
            autoSavePending.value = false
            if (autoSaveQueued.value) {
                autoSaveQueued.value = false
                void syncAutoSave(getSnapshot())
            }
        }
    }

    /**
     * Versucht einen lokalen Entwurf erneut zu synchronisieren.
     *
     * @returns {void}
     */
    function retryAutoSave() {
        if (!autoSaveDraftHandled.value || !autoSaveDraft.value) return
        void syncAutoSave(JSON.stringify(autoSaveDraft.value.data))
    }

    /**
     * Stellt einen lokal gespeicherten Entwurf wieder her.
     *
     * @returns {void}
     */
    function restoreAutoSaveDraft() {
        if (!autoSaveDraft.value) return
        autoSaveDraftHandled.value = true
        applyDraft(autoSaveDraft.value.data)
        form.clearErrors()
        autoSaveStatus.value = 'Entwurf wiederhergestellt.'
    }

    /**
     * Verwirft einen lokal gespeicherten Entwurf.
     *
     * @returns {void}
     */
    function discardAutoSaveDraft() {
        if (autoSaveDraft.value) {
            clearRiteDraft(rite, form.id, JSON.stringify(autoSaveDraft.value.data))
        }
        autoSaveDraft.value = null
        autoSaveDraftHandled.value = true
    }

    watch(getSnapshot, (snapshot) => queueAutoSave(snapshot))

    onMounted(() => {
        window.addEventListener('online', retryAutoSave)
    })

    onBeforeUnmount(() => {
        window.removeEventListener('online', retryAutoSave)
        if (autoSaveTimer.value !== null) window.clearTimeout(autoSaveTimer.value)
        if (hasUnsavedChanges.value) persistAutoSaveDraft(getSnapshot())
    })

    return {
        autoSaveDraft,
        autoSaveDraftHandled,
        autoSaveStatus,
        hasUnsavedChanges,
        queueAutoSave,
        syncAutoSave,
        retryAutoSave,
        restoreAutoSaveDraft,
        discardAutoSaveDraft,
    }
}
