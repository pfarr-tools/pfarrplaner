import { defineComponent, h, nextTick, reactive } from 'vue'
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach } from 'vitest'
import FuneralEditor from '@/Pages/Rites/FuneralEditor.vue'
import BaptismEditor from '@/Pages/Rites/BaptismEditor.vue'
import WeddingEditor from '@/Pages/Rites/WeddingEditor.vue'
import { useRiteAutosave } from '@/composables/useRiteAutosave'
import { getRiteDraft, saveRiteDraft } from '@/helpers/riteAutoSave'

/**
 * Erstellt eine minimale Komponente mit dem gemeinsamen Autosave-Composable.
 *
 * @param {{ notes?: string, initialUpdatedAt?: string | null }} [options] Startwerte.
 * @returns {{ form: { id: number, notes: string, data: () => Record<string, unknown>, clearErrors: import('vitest').Mock }, applied: Array<Record<string, unknown>>, state: ReturnType<typeof useRiteAutosave>, wrapper: import('@vue/test-utils').VueWrapper }} Testkontext.
 */
function mountAutosaveHarness(options = {}) {
    const form = reactive({
        id: 17,
        notes: options.notes ?? 'alt',
        /**
         * Liefert die aktuellen Formulardaten.
         *
         * @returns {Record<string, unknown>} Formulardaten.
         */
        data() {
            return { id: this.id, notes: this.notes }
        },
        clearErrors: vi.fn(),
    })
    /** @type {Array<Record<string, unknown>>} */
    const applied = []
    /** @type {ReturnType<typeof useRiteAutosave>} */
    let state = /** @type {unknown} */ (null)
    const Harness = defineComponent({
        setup() {
            state = useRiteAutosave({
                rite: 'baptisms',
                updateRoute: 'baptisms.update',
                form,
                initialUpdatedAt:
                    options.initialUpdatedAt === undefined
                        ? '2026-01-01T10:00:00Z'
                        : options.initialUpdatedAt,
                /**
                 * Liefert den serialisierten Formularstand.
                 *
                 * @returns {string} Formulardaten als JSON.
                 */
                getSnapshot: () => JSON.stringify({ id: form.id, notes: form.notes }),
                /**
                 * Übernimmt einen Entwurf in das Testformular.
                 *
                 * @param {Record<string, unknown>} draft Gespeicherter Entwurf.
                 * @returns {void}
                 */
                applyDraft: (draft) => {
                    applied.push(draft)
                    form.notes = String(draft.notes ?? '')
                },
            })
            return state
        },
        /**
         * Rendert einen leeren Platzhalter für die Testkomponente.
         *
         * @returns {import('vue').VNode} Leerer Wurzelknoten.
         */
        render: () => h('div'),
    })
    const wrapper = mount(Harness)
    return { form, applied, state, wrapper }
}

/**
 * Setzt den Online-Zustand des simulierten Browsers.
 *
 * @param {boolean} online Ob der Browser als online gilt.
 * @returns {PropertyDescriptor | undefined} Vorheriger Property-Descriptor.
 */
function setOnline(online) {
    const previous = Object.getOwnPropertyDescriptor(window, 'navigator')
    Object.defineProperty(window, 'navigator', {
        configurable: true,
        value: { onLine: online },
    })
    return previous
}

/**
 * Stellt den vorherigen Navigator-Descriptor wieder her.
 *
 * @param {PropertyDescriptor | undefined} descriptor Vorheriger Descriptor.
 * @returns {void}
 */
function restoreNavigator(descriptor) {
    if (descriptor) {
        Object.defineProperty(window, 'navigator', descriptor)
    }
}

describe('rite editor autosave integration', () => {
    beforeEach(() => {
        window.localStorage.clear()
        window.axios.patch = vi.fn(() => Promise.resolve({ data: {} }))
    })

    it.each([
        ['FuneralEditor', FuneralEditor],
        ['BaptismEditor', BaptismEditor],
        ['WeddingEditor', WeddingEditor],
    ])('%s nutzt den gemeinsamen Autosave-Composable', (_name, editor) => {
        expect(editor.setup).toBeTypeOf('function')
        expect(editor.methods).not.toHaveProperty('queueAutoSave')
        expect(editor.methods).not.toHaveProperty('syncAutoSave')
        expect(editor.methods).not.toHaveProperty('restoreAutoSaveDraft')
    })

    it('preserves edits locally while offline', async () => {
        const navigatorDescriptor = setOnline(false)
        const { form, state, wrapper } = mountAutosaveHarness()

        form.notes = 'Gesprächsnotiz'
        await nextTick()

        expect(getRiteDraft('baptisms', 17)?.data.notes).toBe('Gesprächsnotiz')
        expect(state.hasUnsavedChanges.value).toBe(true)
        expect(state.autoSaveStatus.value).toContain('bei Verbindung')
        restoreNavigator(navigatorDescriptor)
        wrapper.unmount()
    })

    it('synchronisiert einen lokalen Entwurf mit Optimistic Locking', async () => {
        window.axios.patch = vi.fn(() =>
            Promise.resolve({ data: { updated_at: '2026-01-02T10:00:00Z' } }),
        )
        const { form, state, wrapper } = mountAutosaveHarness()

        form.notes = 'Entwurf'
        await nextTick()
        await state.syncAutoSave(JSON.stringify({ id: 17, notes: 'Entwurf' }))
        await flushPromises()

        expect(window.route).toHaveBeenCalledWith('baptisms.update', { modelId: 17 })
        expect(window.axios.patch).toHaveBeenCalledWith(
            '/baptisms.update',
            {
                id: 17,
                notes: 'Entwurf',
                _autosave: true,
                _base_updated_at: '2026-01-01T10:00:00Z',
            },
            { timeout: 10000 },
        )
        expect(getRiteDraft('baptisms', 17)).toBeNull()
        expect(state.autoSaveDraft.value).toBeNull()
        expect(state.hasUnsavedChanges.value).toBe(false)
        expect(state.autoSaveStatus.value).toBe('Alle Änderungen gespeichert.')
        wrapper.unmount()
    })

    it('behält den lokalen Entwurf bei einem Konflikt', async () => {
        saveRiteDraft('baptisms', 17, { id: 17, notes: 'Entwurf' })
        window.axios.patch = vi.fn(() => Promise.reject({ response: { status: 409 } }))
        const { state, wrapper } = mountAutosaveHarness({ notes: 'Entwurf' })

        await state.syncAutoSave(JSON.stringify({ id: 17, notes: 'Entwurf' }))

        expect(state.autoSaveStatus.value).toContain('Konflikt')
        expect(getRiteDraft('baptisms', 17)?.data.notes).toBe('Entwurf')
        expect(state.autoSaveDraft.value?.data.notes).toBe('Entwurf')
        wrapper.unmount()
    })

    it('stellt einen Entwurf wieder her und verwirft ihn anschließend', async () => {
        saveRiteDraft('baptisms', 17, { id: 17, notes: 'Entwurf' })
        const { form, applied, state, wrapper } = mountAutosaveHarness()

        state.restoreAutoSaveDraft()

        expect(applied).toHaveLength(1)
        expect(form.notes).toBe('Entwurf')
        expect(form.clearErrors).toHaveBeenCalledTimes(1)
        expect(state.autoSaveStatus.value).toBe('Entwurf wiederhergestellt.')

        await nextTick()
        state.discardAutoSaveDraft()
        expect(state.autoSaveDraft.value).toBeNull()
        expect(state.autoSaveDraftHandled.value).toBe(true)
        wrapper.unmount()
    })

    it('verwirft einen gespeicherten Entwurf aus dem Browser-Speicher', () => {
        saveRiteDraft('baptisms', 17, { id: 17, notes: 'Entwurf' })
        const { state, wrapper } = mountAutosaveHarness()

        state.discardAutoSaveDraft()

        expect(getRiteDraft('baptisms', 17)).toBeNull()
        expect(state.autoSaveDraft.value).toBeNull()
        wrapper.unmount()
    })

    it('imports a matching funeral JSON package without replacing attachments', async () => {
        const applyFormData = vi.fn()
        const context = {
            myFuneral: {
                id: 11,
                /**
                 * Liefert die Ausgangsdaten des Formulars für den Auto-Save-Test.
                 */
                data: () => ({ id: 11, attachments: [{ id: 2 }], buried_name: 'Old name' }),
            },
            applyFormData,
            autoSaveDraftHandled: false,
            autoSaveStatus: '',
        }
        const event = {
            target: {
                files: [
                    {
                        /**
                         * Liefert den Inhalt der simulierten Importdatei.
                         */
                        text: async () => JSON.stringify({ id: 11, buried_name: 'New name' }),
                    },
                ],
                value: 'selected.json',
            },
        }

        await FuneralEditor.methods.importFromJson.call(context, event)

        expect(event.target.value).toBe('')
        expect(applyFormData).toHaveBeenCalledWith({ buried_name: 'New name' })
        expect(context.autoSaveDraftHandled).toBe(true)
    })
})
