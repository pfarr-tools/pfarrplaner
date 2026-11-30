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
    <div class="template-info-pane">
        <FormInput
            v-model="myTemplate.title"
            label="Titel"
            autofocus
        />
        <FormTextarea
            v-model="myTemplate.description"
            label="Beschreibung"
        />
        <FormInput
            v-model="myTemplate.special_location"
            label="Quelle"
        />
    </div>
</template>

<script>
import FormInput from '../../Ui/forms/FormInput.vue'
import FormTextarea from '../../Ui/forms/FormTextarea.vue'

/**
 * Bearbeitbare Vorlageninformationen.
 *
 * @typedef {Object} EditableTemplateInfo
 * @property {string|null} title Titel der Vorlage.
 * @property {string|null} description Beschreibung der Vorlage.
 * @property {string|null} special_location Quelle der Vorlage.
 * @property {number|string} [id] Datenbankkennung der Vorlage.
 */

export default {
    name: 'InfoPane',
    components: { FormTextarea, FormInput },
    props: {
        modelValue: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
    },
    emits: ['update:modelValue'],
    data() {
        return {
            myTemplate: /** @type {EditableTemplateInfo} */ (
                /** @type {unknown} */ (this.modelValue)
            ),
            editing: false,
        }
    },
    watch: {
        myTemplate: {
            deep: true,
            handler(newValue) {
                this.$emit('update:modelValue', newValue)
            },
        },
    },
    methods: {
        editTemplateInfo() {
            this.editing = true
        },
        saveTemplateInfo() {
            const payload = /** @type {import('@inertiajs/core').RequestPayload} */ (
                /** @type {unknown} */ (this.myTemplate)
            )
            if (this.myTemplate.id === undefined) {
                this.$inertia.post(route('template.store'), payload, {
                    preserveState: false,
                })
            } else {
                this.$inertia.patch(
                    route(
                        'template.update',
                        /** @type {Record<string, unknown>} */ (
                            /** @type {unknown} */ (this.myTemplate.id)
                        ),
                    ),
                    payload,
                    {
                        preserveState: false,
                    },
                )
            }
        },
    },
}
</script>

<style scoped>
.template-editor-info-pane {
    font-size: 0.8em;
}

.litColor {
    border: solid 1px gray;
    min-width: 10px;
    min-height: 10px;
    border-radius: 0;
    display: inline-block;
}
</style>
