<!--
  - Pfarrplaner
  -
  - @package Pfarrplaner
  - @author Christoph Fischer <chris@toph.de>
  - @copyright (c) Christoph Fischer, https://christoph-fischer.org
  - @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
  - @link https://github.com/pfarr-tools/pfarrplaner
  - @version git: $Id$
  -
  -
  - Pfarrplaner is based on the Laravel framework (https://laravel.com).
  - This file may contain code created by Laravel's scaffolding functions.
  -
  - This program is free software: you can redistribute it and/or modify
  - it under the terms of the GNU General Public License as published by
  - the Free Software Foundation, either version 3 of the License, or
  - (at your option) any later version.
  -
  - This program is distributed in the hope that it will be useful,
  - but WITHOUT ANY WARRANTY; without even the implied warranty of
  - MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
  - GNU General Public License for more details.
  -
  - You should have received a copy of the GNU General Public License
  - along with this program.  If not, see <http://www.gnu.org/licenses/>.
  -->

<script>
/** @typedef {{ element?: Element | null, setContent: (value: string) => void, on: (event: string, callback: (payload: { getHTML: () => string }) => void) => void, setParentComponent: (component: unknown) => void }} EditorApi */

export default {
    name: 'EditorContent',
    props: {
        editor: {
            default: null,
            /** @type {import('vue').PropType<EditorApi | null>} */
            type: Object,
        },
        value: {
            default: '',
            type: String,
        },
    },
    emits: ['input'],

    /**
     * Hält die Editor-Instanz lokal, damit sie ohne Mutation des Props verwaltet werden kann.
     *
     * @returns {{ localEditor: EditorApi | null }} Lokaler Komponentenzustand.
     */
    data() {
        return {
            localEditor: /** @type {EditorApi | null} */ (null),
        }
    },

    watch: {
        editor: {
            immediate: true,
            /**
             * Bindet den Editor-Inhalt beim Wechsel der Editor-Instanz.
             *
             * @param {EditorApi | null} editor Neue Editor-Instanz.
             * @returns {void}
             */
            handler(editor) {
                if (!editor || !editor.element) return

                this.localEditor = editor
                editor.setContent(this.value)
                editor.on('update', (/** @type {{ getHTML: () => string }} */ payload) => {
                    this.$emit('input', payload.getHTML())
                })

                this.$nextTick(() => {
                    if (!editor.element) return
                    this.$el.appendChild(editor.element.firstChild)
                    editor.setParentComponent(this)
                })
            },
        },
        value: {
            /**
             * Übernimmt geänderte Inhalte in den Editor.
             *
             * @param {string} value Neuer Inhalt.
             * @returns {void}
             */
            handler(value) {
                if (!this.editor) return
                this.editor.setContent(value)
            },
        },
    },

    beforeUnmount() {
        if (this.localEditor) this.localEditor.element = this.$el
    },

    /**
     * Erzeugt das leere Wurzelelement für den Editor-Inhalt.
     *
     * @param {(tag: string) => import('vue').VNode} createElement Render-Funktion.
     * @returns {import('vue').VNode} Erzeugtes Wurzelelement.
     */
    render(createElement) {
        return createElement('div')
    },
}
</script>

<style scoped>
.ProseMirror {
    border: 1px solid #ced4da;
    border-radius: 0;
    box-shadow: inset 0 0 0 transparent;
    transition:
        border-color 0.15s ease-in-out,
        box-shadow 0.15s ease-in-out;
    padding: 0.375rem 0.75rem;
}

.ProseMirror-focused {
    border-color: #80bdff !important;
}
</style>
