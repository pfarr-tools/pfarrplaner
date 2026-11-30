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
        :label="label"
        :help="help"
        :is-checked-item="isCheckedItem"
        :pre-label="preLabel"
    >
        <VueDatePicker
            :model-value="internalRange"
            range
            multi-calendars
            :inline="inline"
            timezone="Europe/Berlin"
            :locale="dpLocale"
            :formats="{ input: 'dd.MM.yyyy' }"
            :enable-time-picker="false"
            text-input
            :text-input-options="{ format: 'dd.MM.yyyy' }"
            auto-apply
            :disabled="disabled"
            @update:model-value="onRangeChange"
        />
    </FormGroup>
</template>

<script>
import { VueDatePicker } from '@vuepic/vue-datepicker'
import FormGroup from '../forms/FormGroup.vue'
import * as dateFnsLocales from 'date-fns/locale'
import {
    formatPlannerDateForDisplay,
    plannerValueToPickerDate,
} from '../../../helpers/plannerDates'

export default {
    name: 'DateRangeInput',
    components: { FormGroup, VueDatePicker },

    props: {
        modelValue: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: null,
        },
        from: {
            type: null,
            default: null,
        },
        to: {
            type: null,
            default: null,
        },
        label: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        preLabel: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        help: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        isCheckedItem: Boolean,
        disabled: Boolean,
        inline: {
            /** @type { import('vue').PropType<boolean> } */
            type: Boolean,
            default: false,
        },
    },

    emits: ['update:modelValue', 'input'],

    computed: {
        dpLocale() {
            return dateFnsLocales.de
        },

        /**
         * Range prepared for the date picker component.
         *
         * @returns {Date[]|null}
         */
        internalRange() {
            const values =
                this.modelValue && this.modelValue.length === 2
                    ? this.modelValue
                    : this.from && this.to
                      ? [this.from, this.to]
                      : null
            if (!values) return null
            const start = this.toDate(values[0])
            const end = this.toDate(values[1])
            if (!start || !end) return null
            return [start, end]
        },
    },

    methods: {
        /**
         * Convert a planner value into a picker date.
         *
         * @param {unknown} val Planner date value.
         * @returns {Date|null} Picker date.
         */
        toDate(val) {
            return plannerValueToPickerDate(val)
        },

        /**
         * Format a date range for display.
         *
         * @param {Array<Date|null>|null} dates Selected range.
         * @returns {string} Formatted range.
         */
        formatDisplay(dates) {
            if (!dates || !dates[0]) return ''
            const from = formatPlannerDateForDisplay(dates[0])
            if (!dates[1]) return from
            return `${from} – ${formatPlannerDateForDisplay(dates[1])}`
        },

        /**
         * Emit a date range selected in the picker.
         *
         * @param {unknown} range Range emitted by the date picker.
         * @returns {void}
         */
        onRangeChange(range) {
            const values = /** @type {Array<Date|string|null>} */ (range)
            if (!Array.isArray(values) || values.length < 2 || !values[1]) return
            const start = plannerValueToPickerDate(values[0])
            const end = plannerValueToPickerDate(values[1])
            this.$emit('update:modelValue', [start, end])
            this.$emit('input', [start, end])
        },
    },
}
</script>
