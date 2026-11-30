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
    <div>
        <FormSelectize
            v-model="myValue"
            :name="name"
            :items="items"
            :label="label"
            :help="help"
            id-key="id"
            title-key="name"
            @input="handleInput"
        />
    </div>
</template>

<script>
import FormSelectize from '../forms/FormSelectize.vue'
import { resolveApiClient } from '../apiClient.js'

export default {
    name: 'KonfiAppEventTypeSelect',
    components: { FormSelectize },
    props: {
        city: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        name: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        modelValue: {
            /** @type {import('vue').PropType<string | number | Record<string, unknown> | null>} */
            type: [String, Number, Object],
            default: undefined,
        },
        value: {
            /** @type {import('vue').PropType<number | null>} */
            type: Number,
            default: null,
        },
        label: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        help: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
    },
    emits: ['input', 'update:modelValue'],
    data() {
        return {
            items: /** @type {Array<Record<string, unknown>>} */ ([]),
            myValue: this.modelValue !== undefined ? this.modelValue : this.value,
        }
    },
    created() {
        resolveApiClient(this.$api)
            .get('/api/city/' + String(this.city?.['id']) + '/konfiapp-types')
            .then((response) => {
                return response.data
            })
            .then((data) => {
                this.items = Array.isArray(data) ? data : []
            })
    },
    methods: {
        /**
         * Emit the selected event type.
         *
         * @param {unknown} e Value emitted by the multiselect.
         * @returns {void}
         */
        handleInput(e) {
            const value = e && typeof e === 'object' && 'id' in e ? e.id : e
            this.$emit('input', value)
            this.$emit('update:modelValue', value)
        },
    },
}
</script>

<style scoped></style>
