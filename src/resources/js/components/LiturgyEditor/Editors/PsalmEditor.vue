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
    <div class="liturgy-item-psalm-editor">
        <FormInput
            id="psalmEditorTitle"
            :model-value="editedElement.title ?? null"
            label="Titel im Ablaufplan"
            @update:model-value="editedElement.title = $event"
        />
        <div v-if="psalms === null">Bitte warten, Liste der Psalmen wird geladen...</div>
        <div v-else>
            <FormSelectize
                name="psalm"
                label="Psalm"
                :value="selectedPsalm"
                :options="psalms"
                :settings="{ searchField: ['name'] }"
                @input="handlePsalmSelection"
            />
            <div v-if="editedElement.data.psalm.id == -1 || editPsalm">
                <FormInput
                    id="psalmTitle"
                    :model-value="editedElement.data.psalm.title ?? null"
                    label="Titel des Psalms"
                    @update:model-value="editedElement.data.psalm.title = $event"
                />
                <FormTextarea
                    id="psalmIntro"
                    v-model="editedElement.data.psalm.intro"
                    label="Einleitende Worte"
                    placeholder="Leer lassen, wenn es keinen spezielle Einleitungstext gibt"
                />
                <FormTextarea
                    id="psalmText"
                    v-model="editedElement.data.psalm.text"
                    label="Text"
                    :rows="10"
                />
                <FormTextarea
                    id="psalmCopyrights"
                    v-model="editedElement.data.psalm.copyrights"
                    label="Copyrights"
                />
                <div class="row">
                    <div class="col-11">
                        <FormTextarea
                            id="psalmSongbook"
                            v-model="editedElement.data.psalm.songbook"
                            label="Liederbuch"
                        />
                    </div>
                    <div class="col-1">
                        <FormInput
                            id="psalmSongbookAbbreviation"
                            :model-value="editedElement.data.psalm.songbook_abbreviation ?? null"
                            label="Abkürzung"
                            @update:model-value="
                                editedElement.data.psalm.songbook_abbreviation = $event
                            "
                        />
                    </div>
                </div>
                <FormInput
                    id="psalmReference"
                    :model-value="editedElement.data.psalm.reference ?? null"
                    label="Liednummer"
                    @update:model-value="editedElement.data.psalm.reference = $event"
                />
                <div class="form-group">
                    <button
                        v-if="!editPsalm"
                        class="btn btn-sm btn-light"
                        @click.prevent="saveText"
                    >
                        Als neuen Psalm speichern
                    </button>
                    <button
                        v-if="editPsalm"
                        class="btn btn-sm btn-light"
                        :title="
                            psalmIsDirty ? 'Es existieren ungespeicherte Änderungen am Lied.' : ''
                        "
                        @click.prevent="updateText"
                    >
                        <span
                            v-if="psalmIsDirty"
                            class="mdi mdi-alert"
                            style="color: red"
                        />
                        Änderungen am Psalm speichern
                    </button>
                </div>
            </div>
            <div v-else>
                <button
                    class="btn btn-sm btn-light"
                    @click.prevent="editPsalm = true"
                >
                    Psalm bearbeiten
                </button>
                <div class="liturgical-text-quote">
                    <p v-if="editedElement.data.psalm.title">
                        <b>{{ editedElement.data.psalm.title }}</b>
                    </p>
                    <p v-if="editedElement.data.psalm.intro">
                        <i>{{ editedElement.data.psalm.intro }}</i>
                    </p>
                    <Nl2br
                        v-if="editedElement.data.psalm.text"
                        tag="p"
                        :text="editedElement.data.psalm.text"
                    />
                </div>
                <TextStats :text="editedElement.data.psalm.text ?? null" />
            </div>
        </div>
    </div>
</template>

<script>
import Nl2br from '../../Ui/Nl2br.vue'
import FormInput from '../../Ui/forms/FormInput.vue'
import FormSelectize from '../../Ui/forms/FormSelectize.vue'
import FormTextarea from '../../Ui/forms/FormTextarea.vue'
import TextStats from '../Elements/TextStats.vue'
import { typedApi } from '../Types/ApiClient.js'

export default {
    name: 'PsalmEditor',
    components: {
        FormTextarea,
        FormInput,
        TextStats,
        Nl2br,
        FormSelectize,
    },
    props: {
        element: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').PsalmItem>} */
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
    },
    data() {
        const emptyPsalm = {
            id: -1,
            title: '',
            intro: '',
            text: '',
            copyrights: '',
            songbook: '',
            songbook_abbreviation: '',
            reference: '',
        }

        const editedElement = {
            ...this.element,
            data: { ...this.element.data },
        }
        if (editedElement.data.psalm === undefined || editedElement.data.psalm === null) {
            editedElement.data.psalm = emptyPsalm
        }
        return {
            editedElement: editedElement,
            emptyPsalm: emptyPsalm,
            editPsalm: false,
            psalms: /** @type {import('../Types/LiturgyEditorTypes').Psalm[] | null} */ (null),
            psalmIsDirty: false,
            selectedPsalm: editedElement.data.psalm.id,
        }
    },
    /**
     * Load existing psalms
     * @returns {Promise<void>}
     */
    async created() {
        const response = await typedApi(this.$api)().get(route('api.psalms.index'))
        const psalms = /** @type {import('../Types/LiturgyEditorTypes').Psalm[]} */ (response.data)
        if (psalms) {
            psalms.forEach((psalm) => {
                psalm['name'] = this.displayTitle(psalm)
            })
            this.psalms = psalms
        }
    },
    methods: {
        /**
         * Speichert die Änderungen am Ablaufelement.
         *
         * @returns {void}
         */
        save: function () {
            this.$inertia.patch(
                route('liturgy.item.update', {
                    service: this.service.id,
                    block: this.element.liturgy_block_id,
                    item: this.element.id,
                }),
                /** @type {import('@inertiajs/core').RequestPayload} */ (
                    /** @type {unknown} */ (this.editedElement)
                ),
                { preserveState: false },
            )
        },
        /**
         * Speichert den Psalm als neuen Eintrag in der Bibliothek.
         *
         * @returns {void}
         */
        saveText() {
            typedApi(this.$api)()
                .post(route('api.psalms.store'), this.editedElement.data.psalm)
                .then((response) => {
                    return response.data
                })
                .then((data) => {
                    this.editPsalm = false
                    this.psalms = data.psalms
                    this.editedElement.data.psalm = data.psalm
                    this.psalmIsDirty = false
                })
            this.psalmIsDirty = false
        },
        /**
         * Aktualisiert den Psalm in der Bibliothek.
         *
         * @returns {void}
         */
        updateText() {
            typedApi(this.$api)()
                .patch(
                    route('api.psalm.update', {
                        psalm: this.editedElement.data.psalm.id,
                    }),
                    this.editedElement.data.psalm,
                )
                .then((response) => {
                    return response.data
                })
                .then((data) => {
                    this.editPsalm = false
                    this.psalms = data.psalms
                    this.editedElement.data.psalm = data.psalm
                    this.psalmIsDirty = false
                })
            this.psalmIsDirty = false
        },
        /**
         * Erzeugt die Anzeigebezeichnung eines Psalms.
         *
         * @param {import('../Types/LiturgyEditorTypes').Psalm} psalm Der Psalm.
         * @returns {string} Die Anzeigebezeichnung.
         */
        displayTitle(psalm) {
            let title = psalm.title || ''
            if (psalm.reference) {
                title = psalm.reference + ' ' + title
            }
            if (psalm.songbook_abbreviation) {
                title = psalm.songbook_abbreviation + ' ' + title
            } else if (psalm.songbook) {
                title = psalm.songbook + ' ' + title
            }
            return title
        },
        /**
         * Erzeugt den zitierfähigen Text des ausgewählten Psalms.
         *
         * @returns {string} Der formatierte Text.
         */
        quotableText() {
            let text = ''
            const title = this.displayTitle(this.editedElement.data.psalm)
            if (title.trim().length > 0) {
                text = '<b>' + title + '</b>\n\n'
            }
            text = text + this.editedElement.data.psalm.text

            return text
        },
        /**
         * Übernimmt den ausgewählten Psalm in das bearbeitete Element.
         *
         * @param {number | string} e ID des ausgewählten Psalms.
         * @returns {void}
         */
        handlePsalmSelection(e) {
            this.selectedPsalm = e

            let found = /** @type {import('../Types/LiturgyEditorTypes').Psalm | false} */ (false)
            this.psalms?.forEach(function (psalm) {
                if (String(psalm.id) === String(e)) found = psalm
            })
            if (found) this.editedElement.data.psalm = found
            this.psalmIsDirty = this.editPsalm
        },
    },
}
</script>

<style scoped>
.liturgy-item-psalm-editor {
    padding: 5px;
}

.liturgical-text-quote {
    padding: 20px;
    border-left: solid 3px lightgray;
    margin: 10px;
}
</style>
