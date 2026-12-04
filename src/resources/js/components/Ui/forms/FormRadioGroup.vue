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
    <fieldset
        class="form-group form-field"
        :aria-describedby="describedBy || undefined"
    >
        <legend
            v-if="label || preLabel"
            class="control-label form-label mb-2"
        >
            <span v-if="preLabel"
                ><span
                    :class="preLabel"
                    aria-hidden="true"
                /> </span
            >{{ label }}
        </legend>
        <div>
            <div
                v-for="(subLabel, subValue, index) in items"
                :key="subValue"
                class="form-check"
                :class="{ 'form-check-inline': inline }"
            >
                <input
                    :id="`radio${myId}${index}`"
                    class="form-check-input"
                    :class="{ 'is-invalid': hasError }"
                    type="radio"
                    :name="name"
                    :value="subValue"
                    :checked="myValue === normalizeValue(subValue)"
                    :disabled="disabled"
                    :aria-invalid="hasError ? 'true' : 'false'"
                    @input="changed($event)"
                />
                <label
                    class="form-check-label"
                    :for="`radio${myId}${index}`"
                    >{{ subLabel }}</label
                >
            </div>
        </div>
        <small
            v-if="help"
            :id="helpId"
            class="message form-text text-muted"
            >{{ help }}</small
        >
        <div
            v-if="hasError"
            :id="errorId"
            class="message invalid-feedback d-block"
        >
            {{ errorMessage }}
        </div>
    </fieldset>
</template>

<script>
import { uid } from '../../../libraries/uid'
export default {
    name: 'FormRadioGroup',
    props: {
        id: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        label: {
            type: String,
            default: '',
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
        items: {
            type: Object,
            /**
             * Liefert als Standardwert ein leeres Objekt.
             */
            default: () => ({}),
        },
        preLabel: {
            type: String,
            default: '',
        },
        disabled: {
            type: Boolean,
            default: false,
        },
        inline: {
            type: Boolean,
            default: true,
        },
    },
    emits: ['input', 'update:modelValue'],
    data() {
        return {
            myId: this.id || uid(),
            myValue: (this.modelValue !== undefined ? this.modelValue : this.value) || '',
        }
    },
    computed: {
        pageError() {
            if (!this.name) return null
            const errors = this.$page.props.errors || {}
            if (errors[this.name]) return errors[this.name]

            for (const bag of Object.values(errors)) {
                if (bag && typeof bag === 'object' && bag[this.name]) {
                    return bag[this.name]
                }
            }

            return null
        },
        errorMessage() {
            const message = this.pageError
            if (!message) return ''
            return Array.isArray(message) ? message.join(' ') : message
        },
        hasError() {
            return this.errorMessage !== ''
        },
        helpId() {
            return `${this.myId}Help`
        },
        errorId() {
            return `${this.myId}Error`
        },
        describedBy() {
            return [this.help ? this.helpId : null, this.hasError ? this.errorId : null]
                .filter(Boolean)
                .join(' ')
        },
    },
    watch: {
        modelValue(v) {
            this.myValue = v
        },
        value(v) {
            if (this.modelValue === undefined) this.myValue = v
        },
    },
    methods: {
        /**
         * Convert a radio value into its runtime type.
         *
         * @param {unknown} value Raw radio value.
         * @returns {unknown} Normalized value.
         */
        normalizeValue(value) {
            if (value === '') return ''
            if (!isNaN(Number(value)) && value !== null && value !== false)
                return parseInt(String(value))
            return value
        },
        /**
         * Update the selected radio value and notify listeners.
         *
         * @param {Event} event Change event of a radio input.
         * @returns {void}
         */
        changed(event) {
            const target = /** @type {HTMLInputElement & {value: string|string[]}} */ (event.target)
            /** @type {string|number} */
            let result = Array.isArray(target.value) ? (target.value[0] ?? '') : target.value
            if (result !== '' && !isNaN(Number(result))) result = parseInt(String(result))
            if (target.checked) {
                this.myValue = result
                this.$emit('input', result)
                this.$emit('update:modelValue', result)
            }
        },
    },
}
</script>

<style scoped>
.message {
    font-size: 0.8em;
}
</style>
