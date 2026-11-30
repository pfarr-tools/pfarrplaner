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
    <div class="liturgy-item-reading-editor">
        <FormInput
            id="readingEditorTitle"
            :model-value="editedElement.title ?? null"
            label="Titel im Ablaufplan"
            @update:model-value="editedElement.title = $event"
        />
        <FormTextarea
            v-model="editedElement.data.intro"
            label="Hinführung zur Lesung"
            class="mb-1"
        />
        <FormBibleReferenceInput
            :model-value="editedElement.data.reference ?? null"
            :sources="textSources"
            :allow-own-version="true"
            @update:model-value="editedElement.data.reference = $event"
        />
        <div
            v-if="
                editedElement.data.reference
                    ? editedElement.data.reference.includes('[Eigener Text]')
                    : false
            "
            :key="editedElement.data.reference"
        >
            <FormTextarea
                v-model="editedElement.data.customText"
                label="Eigener Text"
            />
            <FormInput
                :model-value="editedElement.data.customSource ?? null"
                label="Eigene Quellenangabe"
                @update:model-value="editedElement.data.customSource = $event"
            />
        </div>
        <FormCheck
            v-model="editedElement.data.showInHandouts"
            label="Diese Lesung in Liedzetteln usw. mit ausgeben."
        />
    </div>
</template>

<script>
import FormBibleReferenceInput from '../../Ui/forms/FormBibleReferenceInput.vue'
import FormTextarea from '../../Ui/forms/FormTextarea.vue'
import FormCheck from '../../Ui/forms/FormCheck.vue'
import FormInput from '../../Ui/forms/FormInput.vue'
import { getTextSources } from '../../../libraries/TextSources'
const axios = window.axios

export default {
    name: 'ReadingEditor',
    components: { FormInput, FormCheck, FormTextarea, FormBibleReferenceInput },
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
    },
    data() {
        const e = this.element

        // initialize missing fields
        e.data = {
            intro: '',
            reference: '',
            customText: '',
            customSource: '',
            fullText: '',
            showInHandouts: false,
            ...e.data,
        }

        const textSources = getTextSources(this.service)

        return {
            editedElement: e,
            textSources,
        }
    },
    watch: {
        'editedElement.data.reference'() {
            this.updateFullText()
        },
        'editedElement.data.customText'(val) {
            if (
                this.editedElement.data.reference &&
                this.editedElement.data.reference.includes('[Eigener Text]')
            ) {
                this.editedElement.data.fullText = val || ''
            }
        },
    },
    mounted() {
        if (this.editedElement.data.reference) this.updateFullText()
    },
    methods: {
        /**
         * Lädt den Fulltext der ausgewählten Bibelstelle.
         *
         * @returns {void}
         */
        updateFullText() {
            const ref = this.editedElement.data.reference
            if (!ref) return
            if (ref.includes('[Eigener Text]')) {
                this.editedElement.data.fullText = this.editedElement.data.customText || ''
                return
            }
            const parts = ref.split('[')
            const myReference = parts[0]?.trim() ?? ''
            const myVersion = parts.length > 1 ? (parts[1]?.replace(']', '').trim() ?? '') : ''
            axios
                .get(route('bible.text', { reference: myReference, version: myVersion }))
                .then((result) => {
                    this.editedElement.data.fullText = result.data.text
                })
        },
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
                    /** @type {unknown} */ (this.element)
                ),
                { preserveState: false },
            )
        },
    },
}
</script>

<style scoped>
.liturgy-item-reading-editor {
    padding: 5px;
}
</style>
