import BaptismEditor from '@/Pages/Rites/BaptismEditor.vue'
import WeddingEditor from '@/Pages/Rites/WeddingEditor.vue'

describe('rite editor registration form uploader', () => {
    it.each([
        ['BaptismEditor', BaptismEditor],
        ['WeddingEditor', WeddingEditor],
    ])(
        '%s registers the uploader component',
        /**
         * Prüft die Registrierung des Anmeldeformular-Uploaders.
         *
         * @param {string} _name Name des Editors.
         * @param {Object} editor Editor-Komponente.
         * @returns {void}
         */
        (_name, editor) => {
            expect(editor.components.FormFileUploader).toBeDefined()
        },
    )
})
