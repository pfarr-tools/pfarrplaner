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
        <date-picker
            :id="field.fieldId"
            :name="name"
            :model-value="currentValue"
            :config="myDatePickerConfig"
            :iso-date="isoDate"
            :disabled="disabled"
            :required="required"
            :aria-required="required ? 'true' : 'false'"
            :aria-invalid="field.error ? 'true' : 'false'"
            :aria-describedby="field.describedBy || undefined"
            @update:model-value="handleModelUpdate"
            @input="handleInputEvent"
            @dp-update="$emit('dp-update', $event)"
        />
    </FormGroup>
</template>

<script>
import FormGroup from './FormGroup.vue'
import { uid } from '../../../libraries/uid'
import { DateTime } from 'luxon'

/**
 * Konfiguration des Datumsauswahl-Feldes.
 *
 * @typedef {Object} DatePickerConfig
 * @property {string} [locale] Gebietsschema für die Anzeige.
 * @property {string} [format] Anzeigeformat im Moment-Stil.
 * @property {boolean} [showClear] Löschen-Schaltfläche anzeigen.
 */

export default {
    name: 'FormDatePicker',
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
        config: {
            /** @type {import('vue').PropType<Record<string, unknown>>} */
            type: Object,
            default: null,
        },
        isoDate: Boolean,
    },
    emits: ['input', 'update:modelValue', 'dp-update'],
    data() {
        /** @type {DatePickerConfig} */
        const myDatePickerConfig = /** @type {DatePickerConfig} */ (
            /** @type {unknown} */ (
                this.config || { locale: 'de', format: 'DD.MM.YYYY', showClear: true }
            )
        )
        return {
            myId: this.id || uid(),
            myDatePickerConfig,
        }
    },
    computed: {
        currentValue() {
            return this.modelValue !== undefined ? this.modelValue : this.value
        },
    },
    methods: {
        /**
         * Translate a moment-style format into a Luxon format.
         *
         * @param {string|undefined} format Moment-style format.
         * @returns {string} Luxon format.
         */
        toLuxonFormat(format) {
            return (format || 'DD.MM.YYYY').replace(/DD/g, 'dd').replace(/YYYY/g, 'yyyy')
        },
        /**
         * Interpret local date parts in the Berlin timezone.
         *
         * @param {import('luxon').DateTime} parts Source date containing the parts.
         * @returns {import('luxon').DateTime} DateTime in Berlin.
         */
        berlinFromLocalParts(parts) {
            return DateTime.fromObject(
                {
                    year: parts.year,
                    month: parts.month,
                    day: parts.day,
                    hour: parts.hour || 0,
                    minute: parts.minute || 0,
                    second: parts.second || 0,
                    millisecond: parts.millisecond || 0,
                },
                {
                    zone: 'Europe/Berlin',
                    locale: this.myDatePickerConfig.locale || 'de',
                },
            )
        },
        /**
         * Convert an accepted date value into an ISO string.
         *
         * @param {unknown} value Date value to convert.
         * @returns {unknown} ISO string or the original value.
         */
        toIsoDate(value) {
            if (!value) return value

            const luxonFormat = this.toLuxonFormat(this.myDatePickerConfig.format)
            let dateTime = null

            if (value instanceof Date) {
                const local = DateTime.fromJSDate(value)
                dateTime = this.berlinFromLocalParts(local)
            } else if (typeof value === 'string' && value.includes('T')) {
                const iso = DateTime.fromISO(value, { setZone: true })
                if (iso.isValid) {
                    dateTime = this.berlinFromLocalParts(iso)
                }
            }

            if (!dateTime && this.myDatePickerConfig.format === 'DD.MM.YYYY') {
                dateTime = DateTime.fromFormat(String(value), luxonFormat, {
                    zone: 'Europe/Berlin',
                    locale: this.myDatePickerConfig.locale || 'de',
                })
            }

            if (!dateTime) {
                dateTime = DateTime.fromFormat(String(value), luxonFormat, {
                    zone: 'Europe/Berlin',
                    locale: this.myDatePickerConfig.locale || 'de',
                })
            }

            return dateTime.isValid ? dateTime.toUTC().toISO() : value
        },
        /**
         * Emit a date picker model update.
         *
         * @param {unknown} value Value emitted by the date picker.
         * @returns {void}
         */
        handleModelUpdate(value) {
            this.$emit('update:modelValue', this.isoDate ? this.toIsoDate(value) : value)
        },
        /**
         * Emit a raw input event value.
         *
         * @param {unknown} e Input event or plain value.
         * @returns {void}
         */
        handleInputEvent(e) {
            const event = /** @type {Event|null} */ (e)
            const value = event?.target ? /** @type {HTMLInputElement} */ (event.target).value : e
            let out
            if (this.isoDate) {
                out = this.toIsoDate(value)
            } else {
                out = value
            }
            this.$emit('input', out)
        },
    },
}
</script>

<style scoped></style>
