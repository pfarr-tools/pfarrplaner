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
    <div class="liturgy-item-freetext-editor">
        <FormInput
            id="freetextEditorTitle"
            :model-value="editedElement.title ?? null"
            label="Titel im Ablaufplan"
            @update:model-value="editedElement.title = $event"
        />

        <LiturgyTextEditor
            v-model="editedElement.data.description"
            :settings="myEditorSettings"
            label="Notizen"
            :service="service"
        />
        <TextStats :text="editedElement.data.description" />

        <RichTextEditor
            v-model="editedElement.data.handoutText"
            label="Text für Liedblätter ,usw."
            :settings="myEditorSettings"
        />
        <FormCheck
            v-model="editedElement.data.handoutSuppressTitle"
            label="Titel in Liedblättern, usw. unterdrücken"
            class="mb-1"
        />
        <FormTextarea
            v-model="editedElement.data.slideText"
            label="Text für Folien"
            class="mb-1"
            help="--- als Trenner für neue Folie verwenden"
        />
    </div>
</template>

<script>
import TextStats from '../Elements/TextStats.vue'
import FormInput from '../../Ui/forms/FormInput.vue'
import RelativeDate from '@pfarr.tools/relative-date'
import LiturgyTextEditor from './Elements/LiturgyTextEditor.vue'
import FormTextarea from '../../Ui/forms/FormTextarea.vue'
import RichTextEditor from './Elements/RichTextEditor.vue'
import FormCheck from '../../Ui/forms/FormCheck.vue'

/**
 * @typedef {import('../Types/LiturgyEditorTypes').LiturgyItemData & {
 *     description: string,
 *     handoutText: string,
 *     handoutSuppressTitle: boolean,
 *     slideText: string
 * }} NormalizedFreetextData
 */
/**
 * @typedef {import('../Types/LiturgyEditorTypes').LiturgyItem & {
 *     data: NormalizedFreetextData
 * }} NormalizedFreetextItem
 */

export default {
    name: 'FreetextEditor',
    components: {
        FormCheck,
        RichTextEditor,
        FormTextarea,
        LiturgyTextEditor,
        FormInput,
        TextStats,
    },
    inject: ['lists'],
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
        markers: {
            type: Object,
            default: null,
        },
    },
    data() {
        const e = this.element

        /** @type {NormalizedFreetextData} */
        const data = {
            ...e.data,
            description: e.data.description ?? '',
            handoutText: e.data.handoutText ?? '',
            handoutSuppressTitle: e.data.handoutSuppressTitle ?? false,
            slideText: e.data.slideText ?? '',
        }
        e.data = data

        /** @type {import('../Types/LiturgyEditorTypes').ReplacementMenu[]} */
        const replacementMenus = []

        this.service.funerals.forEach((funeral) => {
            /** @type {import('../Types/LiturgyEditorTypes').ReplacementMenu} */
            const menu = {
                icon: 'mdi mdi-grave-stone',
                show: false,
                items: {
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
            }
            if (funeral.buried_name !== undefined) menu.title = funeral.buried_name
            replacementMenus.push(menu)
        })

        return {
            apiToken: /** @type {import('../Types/LiturgyEditorTypes').LiturgyPageProps} */ (
                /** @type {unknown} */ (this.$page.props)
            ).currentUser.data.api_token,
            editedElement: /** @type {NormalizedFreetextItem} */ (e),
            selectedText: '',
            showTextDropdown: false,
            showBibleImportDropdown: false,
            showWordImportDropdown: false,
            insertBibleReference: '',
            replacementMenus,
            myEditorSettings: {},
        }
    },
    methods: {
        /**
         * Gibt das Textfeld des Editors zurück.
         *
         * @returns {HTMLTextAreaElement | undefined} Das Textfeld, sofern es gemountet ist.
         */
        textEditor() {
            return /** @type {HTMLTextAreaElement | undefined} */ (
                /** @type {unknown} */ (this.$refs['textEditor'])
            )
        },
        /**
         * Fügt Text an der aktuellen Cursorposition in das Textfeld ein.
         *
         * @param {string} text Einzufügender Text.
         * @returns {void}
         */
        insertText(text) {
            const myField = this.textEditor()
            if (!myField) return

            if (myField.selectionStart || myField.selectionStart === 0) {
                const startPos = myField.selectionStart
                const endPos = myField.selectionEnd
                this.editedElement.data.description =
                    myField.value.substring(0, startPos) +
                    text +
                    myField.value.substring(endPos, myField.value.length)
                myField.focus()
                myField.selectionStart = myField.selectionEnd = myField.selectionEnd + text.length
            } else {
                this.editedElement.data.description += text
                myField.focus()
            }
        },
        /**
         * Schaltet das Text-Dropdown um.
         *
         * @returns {void}
         */
        toggleTextDropdown() {
            this.showTextDropdown = !this.showTextDropdown
            if (!this.showTextDropdown) this.textEditor()?.focus()
        },
        /**
         * Schaltet das Bibeltext-Dropdown um.
         *
         * @returns {void}
         */
        toggleBibleImportDropdown() {
            this.showBibleImportDropdown = !this.showBibleImportDropdown
            if (!this.showBibleImportDropdown) this.textEditor()?.focus()
        },
        /**
         * Schaltet das Word-Dokument-Dropdown um.
         *
         * @returns {void}
         */
        toggleWordImportDropdown() {
            this.showWordImportDropdown = !this.showWordImportDropdown
            if (!this.showWordImportDropdown) this.textEditor()?.focus()
        },
        /**
         * Übernimmt die ausgewählte Bibelstelle in den Text.
         *
         * @returns {void}
         */
        insertBibleText() {
            this.insertText(this.insertBibleReference)
            this.showBibleImportDropdown = false
            this.insertBibleReference = ''
            this.textEditor()?.focus()
        },
    },
}
</script>

<style scoped>
.liturgy-item-freetext-editor {
    padding: 5px;
}

.help {
    margin-top: 0.5em;
    margin-bottom: 0.5em;
    font-size: 0.8em;
}

.help-title {
    font-weight: bold;
    margin-bottom: 0.25em;
}

.dropdown-menu {
    width: 100% !important;
}
</style>
