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
    <div class="liturgy-text-editor form-group">
        <label>{{ myLabel }}</label>
        <div
            v-if="editor"
            class="tiptap-toolbar btn-toolbar mb-1"
        >
            <button
                v-if="mySettings.toolbar.bold"
                class="btn btn-sm btn-outline-secondary me-1"
                :class="{ active: editor.isActive('bold') }"
                title="Fett"
                @click.prevent="editor.chain().focus().toggleBold().run()"
            >
                <b>B</b>
            </button>
            <button
                v-if="mySettings.toolbar.italic"
                class="btn btn-sm btn-outline-secondary me-1"
                :class="{ active: editor.isActive('italic') }"
                title="Kursiv"
                @click.prevent="editor.chain().focus().toggleItalic().run()"
            >
                <i>I</i>
            </button>
            <button
                v-if="mySettings.toolbar.underline"
                class="btn btn-sm btn-outline-secondary me-2"
                :class="{ active: editor.isActive('underline') }"
                title="Unterstrichen"
                @click.prevent="editor.chain().focus().toggleUnderline().run()"
            >
                <u>U</u>
            </button>
            <button
                v-if="mySettings.toolbar.header"
                class="btn btn-sm btn-outline-secondary me-1"
                :class="{ active: editor.isActive('heading', { level: 1 }) }"
                title="Überschrift"
                @click.prevent="editor.chain().focus().toggleHeading({ level: 1 }).run()"
            >
                H1
            </button>
            <button
                v-if="mySettings.toolbar.blockquote"
                class="btn btn-sm btn-outline-secondary me-2"
                :class="{ active: editor.isActive('blockquote') }"
                title="Zitat"
                @click.prevent="editor.chain().focus().toggleBlockquote().run()"
            >
                &ldquo;
            </button>
            <template v-if="mySettings.toolbar.formats && mySettings.toolbar.formats.length > 0">
                <button
                    class="btn btn-sm btn-outline-secondary me-1"
                    :class="{ active: editor.isActive('orderedList') }"
                    title="Nummerierte Liste"
                    @click.prevent="editor.chain().focus().toggleOrderedList().run()"
                >
                    1.
                </button>
                <button
                    class="btn btn-sm btn-outline-secondary me-2"
                    :class="{ active: editor.isActive('bulletList') }"
                    title="Aufzählung"
                    @click.prevent="editor.chain().focus().toggleBulletList().run()"
                >
                    &bull;
                </button>
            </template>
            <button
                v-if="mySettings.toolbar.clean"
                class="btn btn-sm btn-outline-secondary me-2"
                title="Formatierung entfernen"
                @click.prevent="editor.chain().focus().unsetAllMarks().clearNodes().run()"
            >
                &#10005;
            </button>
            <button
                class="btn btn-sm btn-outline-secondary me-1"
                title="Aus Worddokument importieren"
                @click.prevent="dialogs.insertWord = true"
            >
                <span class="mdi mdi-file-word" /> Word
            </button>
            <button
                class="btn btn-sm btn-outline-secondary me-1"
                title="Bibeltext hinzufügen"
                @click.prevent="dialogs.insertBible = true"
            >
                <span class="mdi mdi-book-open-variant" /> Bibel
            </button>
            <button
                class="btn btn-sm btn-outline-secondary me-2"
                title="Liturgischen Text hinzufügen"
                @click.prevent="dialogs.insertLiturgic = true"
            >
                <span class="mdi mdi-text" /> Lit. Texte
            </button>

            <QuillDropdown
                v-for="funeralDataset in funeralDataSets"
                :key="funeralDataset.funeral.id ?? ''"
                :label="funeralDataset.funeral.buried_name || ''"
                :title="'Textbausteine zur Beerdigung von ' + funeralDataset.funeral.buried_name"
                icon="mdi mdi-grave-stone"
                :items="funeralDataset.data"
                @input="insertText($event)"
            />

            <QuillDropdown
                v-for="baptismDataset in baptismDataSets"
                :key="baptismDataset.baptism.id ?? ''"
                :label="baptismDataset.baptism.candidate_name || ''"
                :title="'Textbausteine zur Taufe von ' + baptismDataset.baptism.candidate_name"
                icon="mdi mdi-water"
                :items="baptismDataset.data"
                @input="insertText($event)"
            />

            <QuillDropdown
                v-for="weddingDataset in weddingDataSets"
                :key="weddingDataset.wedding.id ?? ''"
                :label="
                    weddingDataset.wedding.spouse1_name +
                    ' &amp; ' +
                    weddingDataset.wedding.spouse2_name
                "
                :title="
                    'Textbausteine zur Trauung von ' +
                    weddingDataset.wedding.spouse1_name +
                    ' und ' +
                    weddingDataset.wedding.spouse2_name
                "
                icon="mdi mdi-ring"
                :items="weddingDataset.data"
                @input="insertText($event)"
            />
        </div>
        <EditorContent
            :editor="editor"
            class="form-control tiptap-editor"
        />

        <InsertLiturgicTextDialog
            v-if="dialogs.insertLiturgic"
            class="dialog"
            :service="service"
            @input="insertLiturgicText"
        />
        <InsertBibleTextDialog
            v-if="dialogs.insertBible"
            class="dialog"
            :service="service"
            @input="insertBibleText"
        />
        <InsertWordDocumentDialog
            v-if="dialogs.insertWord"
            class="dialog"
            @input="insertWordText"
        />
    </div>
</template>

<script>
import { markRaw } from 'vue'
import { Editor, EditorContent } from '@tiptap/vue-3'
import StarterKit from '@tiptap/starter-kit'
import Underline from '@tiptap/extension-underline'
import Placeholder from '@tiptap/extension-placeholder'
import RelativeDate from '@pfarr.tools/relative-date'
import QuillDropdown from '../Quill/QuillDropdown.vue'
import InsertLiturgicTextDialog from '../Dialogs/InsertLiturgicTextDialog.vue'
import InsertBibleTextDialog from '../Dialogs/InsertBibleTextDialog.vue'
import InsertWordDocumentDialog from '../Dialogs/InsertWordDocumentDialog.vue'
import { NameService } from '../../../../libraries/NameService'

/**
 * Liefert ein leeres Objekt als Standardwert für Options-Properties.
 *
 * @returns {Object} Ein neues, leeres Objekt.
 */
const emptyObjectDefault = () => ({})

export default {
    name: 'LiturgyTextEditor',
    components: {
        InsertWordDocumentDialog,
        InsertBibleTextDialog,
        InsertLiturgicTextDialog,
        QuillDropdown,
        EditorContent,
    },
    inject: ['lists'],
    props: {
        service: {
            /** @type {import('vue').PropType<import('../../Types/LiturgyEditorTypes').Service>} */
            type: Object,
            required: true,
        },
        modelValue: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        settings: {
            /** @type {import('vue').PropType<Record<string, unknown>>} */
            type: Object,
            default: emptyObjectDefault,
        },
        label: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
    },
    emits: ['update:modelValue'],
    data() {
        const funeralDataSets =
            /** @type {Array<{ funeral: import('../../Types/LiturgyEditorTypes').RiteEvent, data: Record<string, string | number | undefined> }>} */ ([])
        this.service.funerals.forEach((funeral) => {
            funeralDataSets.push({
                funeral: funeral,
                data: {
                    Geburtsdatum: moment(funeral.dob).locale('de').format('LL'),
                    Sterbedatum: moment(funeral.dod).locale('de').format('LL'),
                    'Sterbedatum (relativ)': RelativeDate(
                        moment(funeral.dod).format('DD.MM.YYYY'),
                        moment(this.service.date).format('DD.MM.YYYY'),
                    ),
                    Sterbealter: funeral.age,
                    'Lebenszeit in Tagen': moment(funeral.dod)
                        .diff(moment(funeral.dob), 'days')
                        .toLocaleString('de-DE'),
                    Geburtsort: funeral.birth_place,
                    Sterbeort: funeral.death_place,
                    Geburtsname: funeral.birth_name,
                    Rufname: funeral.spoken_name,
                },
            })
        })

        const baptismDataSets =
            /** @type {Array<{ baptism: import('../../Types/LiturgyEditorTypes').RiteEvent, data: Record<string, string> }>} */ ([])
        this.service.baptisms.forEach((baptism) => {
            const nameSet = new NameService(baptism.candidate_name)
            baptismDataSets.push({
                baptism: baptism,
                data: {
                    Name: nameSet.name,
                    Vorname: nameSet.first,
                    Nachname: nameSet.last,
                },
            })
        })

        const weddingDataSets =
            /** @type {Array<{ wedding: import('../../Types/LiturgyEditorTypes').RiteEvent, data: Record<string, string> }>} */ ([])
        this.service.weddings.forEach((wedding) => {
            const nameSet = [
                String(wedding.spouse1_name || '').split(','),
                String(wedding.spouse2_name || '').split(','),
            ]
            weddingDataSets.push({
                wedding: wedding,
                data: {
                    'Name 1': (nameSet[0]?.[1] || '').trim() + ' ' + (nameSet[0]?.[0] || '').trim(),
                    'Vorname 1': (nameSet[0]?.[1] || '').trim(),
                    'Nachname 1': (nameSet[0]?.[0] || '').trim(),
                    'Name 2': (nameSet[1]?.[1] || '').trim() + ' ' + (nameSet[1]?.[0] || '').trim(),
                    'Vorname 2': (nameSet[1]?.[1] || '').trim(),
                    'Nachname 2': (nameSet[1]?.[0] || '').trim(),
                },
            })
        })

        const defaultSettings = {
            toolbar: {
                bold: false,
                italic: false,
                underline: false,
                header: false,
                blockquote: false,
                formats: {},
            },
        }
        const mySettings =
            /** @type {{ toolbar: { formats: string[], clean?: boolean, bold?: boolean, italic?: boolean, underline?: boolean, header?: boolean, blockquote?: boolean } }} */ (
                /** @type {unknown} */ ({ ...defaultSettings, ...this.settings })
            )

        return {
            myLabel: this.label || 'Inhalt',
            mySettings,
            dialogs: {
                insertLiturgic: false,
                insertBible: false,
                insertWord: false,
            },
            funeralDataSets,
            baptismDataSets,
            weddingDataSets,
            editor: markRaw(
                new Editor({
                    content: this.modelValue || '',
                    extensions: [
                        StarterKit,
                        Underline,
                        Placeholder.configure({ placeholder: 'Hier Text eingeben...' }),
                    ],
                    /**
                     * Übernimmt den HTML-Inhalt des Editors in das Modell.
                     */
                    onUpdate: ({ editor }) => {
                        this.$emit('update:modelValue', editor.getHTML())
                    },
                }),
            ),
        }
    },
    watch: {
        modelValue(v) {
            if (v !== this.editor.getHTML()) this.editor.commands.setContent(v || '')
        },
    },
    beforeUnmount() {
        this.editor.destroy()
    },
    methods: {
        /**
         * Insert liturgical text and close its dialog.
         *
         * @param {string | number | undefined} value Text emitted by the dialog.
         */
        insertLiturgicText(value) {
            this.dialogs.insertLiturgic = false
            this.insertText(value, true)
        },
        /**
         * Insert Bible text and close its dialog.
         *
         * @param {string | number | undefined} value Text emitted by the dialog.
         */
        insertBibleText(value) {
            this.dialogs.insertBible = false
            this.insertText(value)
        },
        /**
         * Insert document text and close its dialog.
         *
         * @param {string | number | undefined} value Text emitted by the dialog.
         */
        insertWordText(value) {
            this.dialogs.insertWord = false
            this.insertText(value)
        },
        /**
         * Fügt Text am aktuellen Cursor ein.
         *
         * @param {string | number | undefined} value Einzufügender Text.
         * @param {boolean} _withHtml Ob der Text als HTML eingefügt wird.
         * @returns {void}
         */
        insertText(value, _withHtml = false) {
            if (!value) return
            this.editor.chain().focus().insertContent(String(value)).run()
        },
    },
}
</script>

<style scoped>
.tiptap-editor :deep(.ProseMirror) {
    min-height: 80px;
    outline: none;
    font-family: inherit;
    font-weight: normal;
}
:deep(.ProseMirror p.is-editor-empty:first-child::before) {
    content: attr(data-placeholder);
    float: left;
    color: #adb5bd;
    pointer-events: none;
    height: 0;
}
.dialog {
    min-height: 70vh;
}
</style>
