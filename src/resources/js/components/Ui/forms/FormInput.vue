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
        :label="label"
        :help="help"
        :name="name"
        :pre-label="preLabel"
        :required="required"
        :value="currentValue"
        :is-checked-item="isCheckedItem"
    >
        <input
            :id="field.fieldId"
            :value="currentValue"
            class="form-control"
            :class="{ 'is-invalid': field.error, 'checked-input': isCheckedItem }"
            :type="inputType"
            :autocomplete="autocomplete ?? undefined"
            :inputmode="inputMode"
            :placeholder="placeholder ?? undefined"
            :autofocus="autofocus"
            :disabled="disabled"
            :required="required"
            :aria-required="required ? 'true' : 'false'"
            :aria-invalid="field.error ? 'true' : 'false'"
            :aria-describedby="field.describedBy || undefined"
            :name="name ?? undefined"
            @input="onInput"
        />
    </FormGroup>
</template>

<script>
import FormGroup from './FormGroup.vue'
import { uid } from '../../../libraries/uid'

export default {
    name: 'FormInput',
    components: { FormGroup },
    props: {
        label: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        id: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        type: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: 'text',
        },
        autocomplete: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        inputmode: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        required: {
            type: Boolean,
            default: false,
        },
        name: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        modelValue: {
            /** @type {import('vue').PropType<string | number | null>} */
            type: [String, Number],
            default: undefined,
        },
        value: {
            /** @type {import('vue').PropType<string | number | null>} */
            type: [String, Number],
            default: undefined,
        },
        help: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        placeholder: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        preLabel: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        autofocus: Boolean,
        disabled: {
            type: Boolean,
            default: false,
        },
        handleInput: {
            /** @type {import('vue').PropType<Record<string, unknown>>} */
            type: Object,
            default: null,
        },
        isCheckedItem: {
            type: null,
            default: false,
        },
    },
    emits: ['input', 'update:modelValue'],
    data() {
        return {
            myId: this.id || uid(),
        }
    },
    computed: {
        /**
         * Validated input type for the native input element.
         *
         * @returns {'search'|'text'|'url'|'none'|'email'|'tel'|'numeric'|'decimal'}
         */
        inputType() {
            return /** @type {'search'|'text'|'url'|'none'|'email'|'tel'|'numeric'|'decimal'} */ (
                this.type || 'text'
            )
        },
        /**
         * Validated inputmode for the native input element.
         *
         * @returns {'none'|'text'|'tel'|'url'|'email'|'numeric'|'decimal'|'search'|undefined}
         */
        inputMode() {
            return /** @type {'none'|'text'|'tel'|'url'|'email'|'numeric'|'decimal'|'search'|undefined} */ (
                this.inputmode
            )
        },
        currentValue() {
            return this.modelValue !== undefined ? this.modelValue : this.value
        },
    },
    methods: {
        /**
         * Emit the current value of the text input.
         *
         * @param {Event} event Input event of the text input.
         * @returns {void}
         */
        onInput(event) {
            const value = /** @type {HTMLInputElement} */ (event.target).value
            this.$emit('input', value)
            this.$emit('update:modelValue', value)
        },
    },
}
</script>

<style scoped></style>
