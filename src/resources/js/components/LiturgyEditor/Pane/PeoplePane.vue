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

<template>
    <div class="liturgy-editor-people-pane pe-2">
        <form @submit.prevent="save">
            <label>Verantwortlich</label>
            <Multiselect
                v-model="editedElement.data.responsible"
                name="data[responsible][]"
                mode="tags"
                :groups="true"
                :options="groupedOptions"
                value-prop="id"
                label="name"
                :searchable="true"
                :create-option="createOptionFlag"
                locale="de"
                :no-results-text="{ de: 'Keine Ergebnisse gefunden', en: 'No results found' }"
                :no-options-text="{ de: 'Die Liste ist leer', en: 'The list is empty' }"
            />
            <div
                v-if="agendaMode"
                class="mt-2"
            >
                <label>Beschreibung (Vorlage)</label>
                <div class="tiptap-toolbar btn-group btn-group-sm mb-1">
                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        :class="{ active: editor.isActive('bold') }"
                        title="Fett"
                        @click.prevent="editor.chain().focus().toggleBold().run()"
                    >
                        <span class="mdi mdi-format-bold" />
                    </button>
                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        :class="{ active: editor.isActive('italic') }"
                        title="Kursiv"
                        @click.prevent="editor.chain().focus().toggleItalic().run()"
                    >
                        <span class="mdi mdi-format-italic" />
                    </button>
                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        :class="{ active: editor.isActive('underline') }"
                        title="Unterstrichen"
                        @click.prevent="editor.chain().focus().toggleUnderline().run()"
                    >
                        <span class="mdi mdi-format-underline" />
                    </button>
                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        :class="{ active: editor.isActive('heading', { level: 1 }) }"
                        title="Überschrift"
                        @click.prevent="editor.chain().focus().toggleHeading({ level: 1 }).run()"
                    >
                        <span class="mdi mdi-format-header-1" />
                    </button>
                </div>
                <EditorContent
                    :editor="editor"
                    class="form-control tiptap-editor"
                />
            </div>
            <div
                v-else-if="editedElement.data.agenda_description"
                class="mt-1"
            >
                <small class="text-muted">
                    <RichText :html="editedElement.data.agenda_description" />
                </small>
            </div>
        </form>
    </div>
</template>

<script>
import Multiselect from '@vueform/multiselect'
import '@vueform/multiselect/themes/default.css'
import { markRaw } from 'vue'
import { Editor, EditorContent } from '@tiptap/vue-3'
import StarterKit from '@tiptap/starter-kit'
import Underline from '@tiptap/extension-underline'
import RichText from '@/components/Ui/elements/RichText.vue'

export default {
    name: 'PeoplePane',
    components: { Multiselect, EditorContent, RichText },
    props: {
        element: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').LiturgyItem>} */
            type: Object,
            required: true,
        },
        service: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').Service>} */
            type: Object,
            required: true,
        },
        agendaMode: {
            type: Boolean,
            default: false,
        },
        ministries: {
            /** @type {import('vue').PropType<Record<string, unknown>>} */
            type: Object,
            /**
             * Liefert als Standardwert eine leere Konfiguration.
             */
            default: () => ({}),
        },
    },
    emits: ['save'],
    data() {
        const e = /** @type {import('../Types/LiturgyEditorTypes').PeopleEditorItem} */ (
            /** @type {unknown} */ (this.element)
        )
        const emptyOption =
            /** @type {import('../Types/LiturgyEditorTypes').ResponsibleOption} */ ({
                name: '',
                type: '',
            })
        if (e.data.responsible === undefined || e.data.responsible === null)
            e.data.responsible = [emptyOption]
        if (e.data.responsible.length === 0) e.data.responsible = [emptyOption]
        if (e.data.agenda_description === undefined || e.data.agenda_description === null)
            e.data.agenda_description = ''

        const options =
            /** @type {import('../Types/LiturgyEditorTypes').ResponsibleOption[]} */ ([])
        const pageProps = /** @type {import('../Types/LiturgyEditorTypes').LiturgyPageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )
        const basicMinistries = /** @type {Record<string, string>} */ ({
            pastors: pageProps.labels.pastor,
            organists: pageProps.labels.organist,
            sacristans: pageProps.labels.sacristan,
        })
        const serviceByMinistry =
            /** @type {Record<string, import('../Types/LiturgyEditorTypes').Person[]>} */ (
                /** @type {unknown} */ (this.service)
            )
        for (const ministryIndex in basicMinistries) {
            const ministryLabel = basicMinistries[ministryIndex] ?? ''
            options.push({
                id: 'ministry:' + ministryIndex,
                name: ministryLabel,
                category: ministryLabel,
                type: 'users',
            })
            const ministryPeople = serviceByMinistry[ministryIndex] || []
            ministryPeople.forEach((person) => {
                options.push({
                    id: 'user:' + person.id,
                    name: person.name,
                    category: ministryLabel,
                    type: 'user-check',
                })
            })
        }
        const knownMinistries =
            /** @type {Record<string, import('../Types/LiturgyEditorTypes').Person[]>} */ (
                this.service.ministriesByCategory || {}
            )
        Object.keys(this.ministries).forEach((ministry) => {
            if (knownMinistries[ministry]) {
                options.push({
                    id: 'ministry:' + ministry,
                    name: ministry,
                    category: ministry,
                    type: 'users',
                })
                knownMinistries[ministry].forEach((person) => {
                    options.push({
                        id: 'user:' + person.id,
                        name: person.name,
                        category: ministry,
                        type: 'user-check',
                    })
                })
            }
        }, this)
        e.data.responsible.forEach((item) => {
            if (
                item &&
                typeof item === 'string' &&
                (item.substr(0, 5) === 'free:' || !item.includes(':'))
            ) {
                options.push({
                    id: item,
                    name: item.includes(':') ? (item.split(':')[1] ?? '') : item,
                    category: 'Eigene Eingaben',
                    type: 'user-times',
                })
            }
        })

        return {
            editedElement: e,
            options: options,
            editor: markRaw(
                new Editor({
                    content: e.data.agenda_description || '',
                    extensions: [StarterKit, Underline],
                    /**
                     * Schreibt den HTML-Inhalt des Editors in die Agendabeschreibung.
                     */
                    onUpdate: ({ editor }) => {
                        e.data.agenda_description = editor.getHTML()
                    },
                }),
            ),
        }
    },
    computed: {
        /**
         * Gibt die Verantwortlichen nach Kategorien gruppiert zurück.
         *
         * @returns {Array<{ label: string, options: import('../Types/LiturgyEditorTypes').ResponsibleOption[] }>} Gruppierte Optionen.
         */
        groupedOptions() {
            const groups =
                /** @type {Record<string, import('../Types/LiturgyEditorTypes').ResponsibleOption[]>} */ ({})
            this.options.forEach((opt) => {
                const cat = opt.category || 'Sonstige'
                if (!groups[cat]) groups[cat] = []
                groups[cat].push(opt)
            })
            return Object.entries(groups).map(([label, opts]) => ({ label, options: opts }))
        },
        /**
         * Stellt die Callback-Funktion für das Multiselect-Feld bereit.
         *
         * @returns {boolean} Die Callback-Function in der vom Plugin erwarteten Form.
         */
        createOptionFlag() {
            return /** @type {boolean} */ (/** @type {unknown} */ (this.createFreeOption))
        },
    },
    /**
     * Zerstört den Editor beim Verlassen der Komponente.
     *
     * @returns {void}
     */
    beforeUnmount() {
        this.editor.destroy()
    },
    methods: {
        /**
         * Erzeugt eine freie Option für eine noch unbekannte verantwortliche Person.
         *
         * @param {string} query Eingegebener Name.
         * @returns {import('../Types/LiturgyEditorTypes').ResponsibleOption} Neue Option.
         */
        createFreeOption(query) {
            const newOpt = {
                id: 'free:' + query,
                name: query,
                category: 'Eigene Eingaben',
                type: 'user-times',
            }
            this.options.push(newOpt)
            return newOpt
        },
        /**
         * Gibt das Absenden des Formulars an die Elternkomponente weiter.
         *
         * @returns {void}
         */
        save() {
            this.$emit('save')
        },
    },
}
</script>

<style scoped>
.tiptap-editor :deep(.ProseMirror) {
    min-height: 80px;
    outline: none;
}
</style>
