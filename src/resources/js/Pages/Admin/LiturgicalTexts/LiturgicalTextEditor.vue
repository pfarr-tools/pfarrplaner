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
import { markRaw } from 'vue'
import { Editor, EditorContent } from '@tiptap/vue-3'
import StarterKit from '@tiptap/starter-kit'
import Underline from '@tiptap/extension-underline'

import FormInput from '../../../components/Ui/forms/FormInput.vue'
import FormTextarea from '../../../components/Ui/forms/FormTextarea.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormGroup from '../../../components/Ui/forms/FormGroup.vue'

export default {
    name: 'LiturgicalTextEditor',
    components: {
        FormGroup,
        EditorContent,
        SaveButton,
        NavButton,
        FormSelectize,
        FormTextarea,
        FormInput,
    },
    props: {
        text: {
            /** @type {import('vue').PropType<import('./LiturgicalTextTypes').LiturgicalText>} */
            type: Object,
            required: true,
        },
        codes: {
            /** @type {import('vue').PropType<import('./LiturgicalTextTypes').SelectOption[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Textliste.
             */
            default: () => [],
        },
    },
    data() {
        /** @type {import('./LiturgicalTextTypes').LiturgicalText} */
        const myText = this.text
        return {
            myText,
            replacementOptions: [
                { id: 'funeral', name: 'Beerdigung' },
                { id: 'baptism', name: 'Taufe' },
                { id: 'wedding', name: 'Trauung' },
            ],
            selectizeSettings: {
                /**
                 * Erzeugt eine neue Option aus der Benutzereingabe.
                 *
                 * @param {string} input Benutzereingabe.
                 * @returns {import('./LiturgicalTextTypes').SelectOption} Neue Option.
                 */
                create: function (input) {
                    return { id: input, name: input }
                },
                render: {
                    /**
                     * Rendert den Eintrag zum Anlegen eines neuen Codes.
                     *
                     * @param {{ input: string }} data Selectize-Daten.
                     * @param {(value: string) => string} escape Funktion zum Escapen von HTML.
                     * @returns {string} HTML des Eintrags.
                     */
                    option_create: function (data, escape) {
                        return (
                            '<div class="create">Neuen Code anlegen: <strong>' +
                            escape(data.input) +
                            '</strong>&hellip;</div>'
                        )
                    },
                },
            },
            editor: markRaw(
                new Editor({
                    content: this.text.text || '',
                    extensions: [StarterKit, Underline],
                    /**
                     * Übernimmt den HTML-Inhalt des Editors in den Text.
                     */
                    onUpdate: ({ editor }) => {
                        myText.text = editor.getHTML()
                    },
                }),
            ),
        }
    },
    beforeUnmount() {
        this.editor.destroy()
    },
    methods: {
        saveText() {
            if (this.myText.id) {
                this.$inertia.patch(route('admin.text.update', [this.myText.id]), this.myText)
            } else {
                this.$inertia.post(route('admin.text.store'), this.myText)
            }
        },
        deleteText() {
            if (!confirm('Willst du diesen Text wirklich unwiderruflich löschen?')) return
            this.$inertia.delete(route('admin.text.destroy', [this.myText.id]))
        },
    },
}
</script>

<template>
    <admin-layout title="Text bearbeiten">
        <template #navbar-left>
            <SaveButton
                label="Speichern"
                title="Text speichern"
                @click="saveText"
            />
            <NavButton
                v-if="myText.id"
                class="ms-1"
                title="Text löschen"
                icon="mdi mdi-delete"
                type="danger"
                @click="deleteText"
            >
                Löschen
            </NavButton>
        </template>
        <FormInput
            :model-value="myText.title ?? null"
            label="Titel"
            @update:model-value="myText.title = $event"
        />
        <FormGroup label="Text">
            <EditorContent
                :editor="editor"
                class="form-control tiptap-editor"
            />
        </FormGroup>
        <FormTextarea
            v-model="myText.source"
            label="Quellenangaben"
        />
        <FormTextarea
            v-model="myText.notice"
            label="Anmerkungen"
        />
        <FormSelectize
            v-model="myText.agenda_code"
            label="Code"
            :options="codes"
            :settings="selectizeSettings"
        />
        <FormSelectize
            v-model="myText.needs_replacement"
            label="Enthält Variablen für"
            :options="replacementOptions"
        />
    </admin-layout>
</template>

<style scoped>
.tiptap-editor :deep(.ProseMirror) {
    min-height: 120px;
    outline: none;
}
</style>
