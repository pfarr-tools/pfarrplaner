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

<!--
  Single range datepicker replacing two adjacent <form-date-picker> fields.
  Outputs two hidden <input> elements (nameFrom / nameTo) for native form submission.
  With isoDate enabled, values are submitted as YYYY-MM-DD to avoid UTC shifts.
-->

<template>
    <FormGroup
        :id="myId"
        v-slot="field"
        :input-id="`${myId}Input`"
        :label="label"
    >
        <VueDatePicker
            :id="field.fieldId"
            :model-value="datePickerRange"
            range
            multi-calendars
            timezone="Europe/Berlin"
            :locale="dpLocale"
            :formats="{ input: 'dd.MM.yyyy' }"
            :enable-time-picker="false"
            text-input
            :text-input-options="{ format: 'dd.MM.yyyy' }"
            auto-apply
            :disabled="disabled"
            :aria-describedby="field.describedBy || undefined"
            @update:model-value="onRangeChange"
        />
        <input
            type="hidden"
            :name="nameFrom ?? undefined"
            :value="hiddenFrom"
        />
        <input
            type="hidden"
            :name="nameTo ?? undefined"
            :value="hiddenTo"
        />
    </FormGroup>
</template>

<script>
import { VueDatePicker } from '@vuepic/vue-datepicker'
import FormGroup from './FormGroup.vue'
import * as dateFnsLocales from 'date-fns/locale'
import { uid } from '../../../libraries/uid'
import {
    formatPlannerDateForDisplay,
    plannerValueToPickerDate,
    serializePlannerDateToBerlinDateString,
} from '../../../helpers/plannerDates'

export default {
    name: 'FormDateRangePicker',
    components: { FormGroup, VueDatePicker },

    props: {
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
        nameFrom: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        nameTo: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        isoDate: {
            /** @type { import('vue').PropType<boolean> } */
            type: Boolean,
            default: false,
        },
        disabled: {
            /** @type { import('vue').PropType<boolean> } */
            type: Boolean,
            default: false,
        },
    },

    emits: ['update:from', 'update:to'],

    data() {
        return {
            myId: uid(),
            pickerRange: /** @type {Array<Date|null>} */ ([null, null]),
        }
    },

    computed: {
        dpLocale() {
            return dateFnsLocales.de
        },

        /**
         * Range prepared for the date picker component.
         *
         * @returns {Date[]|undefined}
         */
        datePickerRange() {
            const [start, end] = this.pickerRange
            return start && end ? [start, end] : undefined
        },

        propRange() {
            return [this.from, this.to]
        },

        hiddenFrom() {
            if (!this.from) return ''
            return this.isoDate ? this.formatIsoDate(this.from) : this.formatDisplayDate(this.from)
        },

        hiddenTo() {
            if (!this.to) return ''
            return this.isoDate ? this.formatIsoDate(this.to) : this.formatDisplayDate(this.to)
        },
    },

    watch: {
        propRange: {
            immediate: true,
            handler() {
                this.syncPickerRangeFromProps()
            },
        },
    },

    methods: {
        syncPickerRangeFromProps() {
            const nextRange = [
                plannerValueToPickerDate(this.from),
                plannerValueToPickerDate(this.to),
            ]
            if (!this.isSameRange(this.pickerRange, nextRange)) {
                this.pickerRange = nextRange
            }
        },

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
         * Format a date for display.
         *
         * @param {Date|string|null} value Date to format.
         * @returns {string} Formatted date.
         */
        formatDisplayDate(value) {
            return formatPlannerDateForDisplay(value)
        },

        /**
         * Format a date as an ISO date string.
         *
         * @param {Date|string|null} value Date to format.
         * @returns {string} ISO date string.
         */
        formatIsoDate(value) {
            return serializePlannerDateToBerlinDateString(value)
        },

        /**
         * Compare two dates by timestamp.
         *
         * @param {Date|null} a First date.
         * @param {Date|null} b Second date.
         * @returns {boolean} Whether both dates are equal.
         */
        isSameDate(a, b) {
            if (!a && !b) return true
            if (!a || !b) return false
            return a.getTime() === b.getTime()
        },

        /**
         * Compare two date ranges.
         *
         * @param {Array<Date|null>} a First range.
         * @param {Array<Date|null>} b Second range.
         * @returns {boolean} Whether both ranges are equal.
         */
        /**
         * Compare two date ranges.
         *
         * @param {Array<Date|null>} a First range.
         * @param {Array<Date|null>} b Second range.
         * @returns {boolean} Whether both ranges are equal.
         */
        isSameRange(a, b) {
            return (
                this.isSameDate(a?.[0] || null, b?.[0] || null) &&
                this.isSameDate(a?.[1] || null, b?.[1] || null)
            )
        },

        /**
         * Handle a range selected in the date picker.
         *
         * @param {unknown} range Range emitted by the picker.
         * @returns {void}
         */
        onRangeChange(range) {
            const values = /** @type {Array<Date|null>} */ (range)
            if (!values || !values[0]) {
                this.pickerRange = [null, null]
                this.$emit('update:from', null)
                this.$emit('update:to', null)
                return
            }
            if (values.length < 2 || !values[1]) return
            const start = this.toDate(values[0])
            const end = this.toDate(values[1])
            const nextRange = [start, end]
            if (!this.isSameRange(this.pickerRange, nextRange)) {
                this.pickerRange = nextRange
            }
            if (this.isoDate) {
                const nextFrom = this.formatIsoDate(start)
                const nextTo = this.formatIsoDate(end)
                if (nextFrom !== this.from) {
                    this.$emit('update:from', nextFrom)
                }
                if (nextTo !== this.to) {
                    this.$emit('update:to', nextTo)
                }
            } else {
                const nextFrom = this.formatDisplayDate(start)
                const nextTo = this.formatDisplayDate(end)
                if (nextFrom !== this.from) {
                    this.$emit('update:from', nextFrom)
                }
                if (nextTo !== this.to) {
                    this.$emit('update:to', nextTo)
                }
            }
        },
    },
}
</script>
