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
    <FormGroup
        :id="myId"
        v-slot="field"
        :input-id="`${myId}Input`"
        :name="name"
        :label="label"
        :help="help"
        v-bind="error ? { error } : {}"
    >
        <select
            :id="field.fieldId"
            :name="name ?? undefined"
            class="form-control"
            :class="{ 'is-invalid': field.error }"
            :value="myValue"
            :aria-invalid="field.error ? 'true' : 'false'"
            :aria-describedby="field.describedBy || undefined"
            @input="changed"
        >
            <option
                v-for="day in days"
                :key="day.id"
                :value="day.id"
            >
                {{ moment(day.date).format('DD.MM.YYYY') }}
            </option>
        </select>
    </FormGroup>
</template>

<script>
import FormGroup from '../forms/FormGroup.vue'
import { uid } from '../../../libraries/uid'

/**
 * @typedef {Object} SelectableDay
 * @property {number|string} id Identifier of the day.
 * @property {string|Date} date Date represented by the day.
 */

export default {
    name: 'DaySelect',
    components: { FormGroup },
    props: {
        label: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        id: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        type: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: 'text',
        },
        name: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        modelValue: {
            /** @type {import('vue').PropType<Record<string, unknown>>} */
            type: Object,
            default: null,
        },
        value: {
            /** @type {import('vue').PropType<Record<string, unknown>>} */
            type: Object,
            default: null,
        },
        help: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        placeholder: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        error: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        city: {
            /** @type {import('vue').PropType<Record<string, unknown>>} */
            type: Object,
            default: null,
        },
        days: {
            /** @type {import('vue').PropType<SelectableDay[]>} */
            type: Array,
            /**
             * Liefert als Standardwert ein leeres Array verfügbarer Tage.
             */
            default: () => [],
        },
    },
    emits: ['input', 'update:modelValue'],
    data() {
        /** @type {{ id?: number | string } | null} */
        const initVal = /** @type {{ id?: number | string } | null} */ (
            /** @type {unknown} */ (this.modelValue !== undefined ? this.modelValue : this.value)
        )
        return {
            myId: this.id || uid(),
            myValue: initVal?.id ?? null,
        }
    },
    watch: {
        modelValue(v) {
            this.myValue = v ? v.id : null
        },
        value(v) {
            if (this.modelValue === undefined) this.myValue = v ? v.id : null
        },
    },
    methods: {
        /**
         * Emit the day selected in the dropdown.
         *
         * @param {Event} event Change event of the select element.
         * @returns {void}
         */
        changed(event) {
            const target = /** @type {HTMLSelectElement} */ (event.target).value
            const found = this.days.find((day) => String(day.id) === target)
            if (found) {
                this.myValue = found.id
                this.$emit('input', found)
                this.$emit('update:modelValue', found)
            }
        },
    },
}
</script>

<style scoped></style>
