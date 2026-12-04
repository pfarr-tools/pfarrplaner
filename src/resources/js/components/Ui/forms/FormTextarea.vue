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
    >
        <textarea
            :id="field.fieldId"
            :value="currentValue"
            class="form-control"
            :class="{ 'is-invalid': field.error }"
            :rows="rows"
            :placeholder="placeholder"
            :disabled="disabled"
            :name="name"
            :required="required"
            :aria-required="required ? 'true' : 'false'"
            :aria-invalid="field.error ? 'true' : 'false'"
            :aria-describedby="field.describedBy || undefined"
            @input="onInput"
        />
    </FormGroup>
</template>

<script>
import FormGroup from './FormGroup.vue'
import { uid } from '../../../libraries/uid'
export default {
    name: 'FormTextarea',
    components: { FormGroup },
    props: {
        label: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        id: {
            type: String,
            default: '',
        },
        rows: {
            type: Number,
            default: 5,
        },
        name: {
            type: String,
            default: '',
        },
        modelValue: {
            type: null,
            default: null,
        },
        value: {
            type: String,
            default: '',
        },
        help: {
            type: String,
            default: '',
        },
        placeholder: {
            type: String,
            default: '',
        },
        error: {
            type: String,
            default: '',
        },
        preLabel: {
            type: String,
            default: '',
        },
        required: {
            type: Boolean,
            default: false,
        },
        disabled: {
            type: Boolean,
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
        currentValue() {
            return this.modelValue !== undefined ? this.modelValue : this.value
        },
    },
    methods: {
        /**
         * Emit the current value of the textarea.
         *
         * @param {Event} event Input event of the textarea.
         * @returns {void}
         */
        onInput(event) {
            const value = /** @type {HTMLTextAreaElement} */ (event.target).value
            this.$emit('input', value)
            this.$emit('update:modelValue', value)
        },
    },
}
</script>

<style scoped></style>
