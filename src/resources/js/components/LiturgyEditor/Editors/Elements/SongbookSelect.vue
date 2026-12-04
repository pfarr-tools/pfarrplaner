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
    <div class="songbook-select">
        <div :key="mySongbooks.length">
            <FormSelectize
                v-model="myValue"
                :options="mySongbooks"
                :settings="settings"
                @update:model-value="handleSelect"
            />
        </div>
        <Modal
            v-if="showModal"
            title="Neues Liederbuch anlegen"
            close-button-label="Speichern"
            @close="closeModal"
            @cancel="cancelModal"
            @shown="modalShown"
        >
            <FormInput
                v-model="modalSongbook.name"
                label="Titel"
            />
            <FormInput
                v-model="modalSongbook.code"
                label="Kürzel"
            />
            <FormInput
                :model-value="modalSongbook.isbn ?? null"
                label="ISBN"
                @update:model-value="modalSongbook.isbn = $event"
            />
            <FormTextarea
                v-model="modalSongbook.description"
                label="Beschreibung"
            />
        </Modal>
    </div>
</template>

<script>
import FormSelectize from '../../../Ui/forms/FormSelectize.vue'
import Modal from '../../../Ui/modals/Modal.vue'
import FormInput from '../../../Ui/forms/FormInput.vue'
import FormTextarea from '../../../Ui/forms/FormTextarea.vue'
import { typedApi } from '../../Types/ApiClient.js'

export default {
    name: 'SongbookSelect',
    components: { FormTextarea, FormInput, Modal, FormSelectize },
    props: {
        modelValue: {
            /** @type {import('vue').PropType<number | import('../../Types/LiturgyEditorTypes').EditableSongbook | null>} */
            type: [Number, Object],
            default: null,
        },
        songbooks: {
            /** @type {import('vue').PropType<import('../../Types/LiturgyEditorTypes').EditableSongbook[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Gesangbuchliste.
             */
            default: () => [],
        },
        pivot: {
            /** @type {import('vue').PropType<import('../../Types/LiturgyEditorTypes').EditableSongbook['pivot']>} */
            type: Object,
            /**
             * Liefert als Standardwert ein leeres Gesangbuch-Pivot-Objekt.
             */
            default: () => ({ reference: '', song_id: null, songbook_id: null, color: '' }),
        },
    },
    emits: ['update:modelValue'],
    data() {
        return {
            mySongbooks: [...this.songbooks],
            myValue:
                /** @type {number | import('../../Types/LiturgyEditorTypes').EditableSongbook | null} */ (
                    this.modelValue
                        ? typeof this.modelValue === 'object'
                            ? this.modelValue.id || 0
                            : this.modelValue
                        : null
                ),
            settings: {
                searchField: ['name', 'code'],
                create: this['addSongbook'],
                render: {
                    option_create: function (
                        /** @type {{ input: string }} */ data,
                        /** @type {(value: string) => string} */ escape,
                    ) {
                        return (
                            '<div class="create">Neues Liederbuch anlegen: <strong>' +
                            escape(data.input) +
                            '</strong>&hellip;</div>'
                        )
                    },
                    item: function (
                        /** @type {import('../../Types/LiturgyEditorTypes').EditableSongbook} */ item,
                        /** @type {(value: string) => string} */ escape,
                    ) {
                        return '<div>' + escape(item.name) + ' (' + escape(item.code) + ')</div>'
                    },
                    option: function (
                        /** @type {import('../../Types/LiturgyEditorTypes').EditableSongbook} */ item,
                        /** @type {(value: string) => string} */ escape,
                    ) {
                        return '<div>' + escape(item.name) + ' (' + escape(item.code) + ')</div>'
                    },
                },
            },
            createCallback:
                /** @type {((value: import('../../Types/LiturgyEditorTypes').EditableSongbook) => void) | null} */ (
                    null
                ),
            modalSongbook:
                /** @type {import('../../Types/LiturgyEditorTypes').EditableSongbook} */ ({
                    id: 0,
                    name: '',
                    code: '',
                    isbn: '',
                    description: '',
                }),
            showModal: false,
        }
    },
    watch: {
        modelValue(val) {
            this.myValue = val ? val.id || val : null
        },
    },
    methods: {
        /**
         * Öffnet den Dialog zum Anlegen eines neuen Gesangbuchs.
         *
         * @param {string} item Vorgeschlagener Name.
         * @param {((value: import('../../Types/LiturgyEditorTypes').EditableSongbook) => void) | null} callback Callback des Selectize-Plugins.
         * @returns {void}
         */
        addSongbook(item, callback = null) {
            this.createCallback = callback
            this.modalSongbook = {
                id: 0,
                name: item,
                code: '',
                isbn: '',
                description: '',
                pivot: { reference: '', song_id: null, songbook_id: 0, color: '' },
            }
            this.showModal = true
        },
        /**
         * Setzt den Fokus auf das erste Eingabefeld, sobald der Dialog sichtbar ist.
         *
         * @returns {void}
         */
        modalShown() {
            const input = /** @type {HTMLInputElement | null} */ (this.$el.querySelector('input'))
            input?.focus()
        },
        /**
         * Speichert das neue Gesangbuch und übernimmt die Auswahl.
         *
         * @returns {void}
         */
        closeModal() {
            this.createCallback?.(this.modalSongbook)
            typedApi(this.$api)()
                .post(route('api.songbooks.store'), this.modalSongbook)
                .then((response) => {
                    this.modalSongbook =
                        /** @type {import('../../Types/LiturgyEditorTypes').EditableSongbook} */ (
                            response.data
                        )
                    this.mySongbooks.push(this.modalSongbook)
                    this.myValue = this.modalSongbook.id
                    this.$forceUpdate()
                    this.handleSelect(this.myValue)
                })
            this.showModal = false
        },
        /**
         * Schließt den Dialog ohne zu speichern.
         *
         * @returns {void}
         */
        cancelModal() {
            this.showModal = false
        },
        /**
         * Übernimmt die ausgewählte Gesangbuchzuordnung.
         *
         * @param {number | import('../../Types/LiturgyEditorTypes').EditableSongbook | null | undefined} value Ausgewählte Zuordnung.
         * @returns {void}
         */
        handleSelect(value) {
            const selected = value === undefined ? this.myValue : value
            this.myValue = selected
            const selectedId =
                typeof selected === 'object' && selected !== null
                    ? selected.id || 0
                    : Number(selected || 0)
            const filtered = this.songbooks.filter((item) => {
                return Number(item.id) === selectedId
            })
            if (filtered.length) {
                const chosen = filtered[0]
                if (!chosen) return
                chosen.pivot = this.pivot
                chosen.pivot.songbook_id = selectedId
                this.$emit('update:modelValue', chosen)
            }
        },
    },
}
</script>

<style scoped></style>
