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

<!--
  Compatibility shim: replaces vue-bootstrap-datetimepicker's <date-picker> component.
  Accepts the same :config prop (moment-style format strings) and v-model binding,
  but renders @vuepic/vue-datepicker internally.
-->
<template>
    <VueDatePicker
        v-bind="$attrs"
        :model-value="internalDate"
        :formats="{ input: dpFormat }"
        :enable-time-picker="hasTime"
        :locale="locale"
        :clearable="showClear"
        :disabled="disabled"
        :text-input="textInputConfig"
        auto-apply
        @update:model-value="onDateChange"
    />
</template>

<script>
import { VueDatePicker } from '@vuepic/vue-datepicker'
import * as dateFnsLocales from 'date-fns/locale'
import { DateTime } from 'luxon'

export default {
    name: 'DatePickerShim',
    components: { VueDatePicker },
    inheritAttrs: false,
    props: {
        modelValue: {
            type: null,
            default: null,
        },
        config: {
            type: Object,
            /**
             * Liefert die Standard-Konfiguration für Datumsangaben.
             */
            default: () => ({ locale: 'de', format: 'DD.MM.YYYY' }),
        },
        disabled: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
        isoDate: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
    },
    emits: ['update:modelValue', 'input'],
    data() {
        return { internalDate: this['parseInput']?.(this.modelValue) ?? null }
    },
    computed: {
        momentFormat() {
            return (this.config && this.config['format']) || 'DD.MM.YYYY'
        },
        dpFormat() {
            return this.momentFormat.replace(/DD/g, 'dd').replace(/YYYY/g, 'yyyy')
        },
        localeString() {
            return (this.config && this.config['locale']) || 'de'
        },
        locale() {
            const key = this.localeString.replace('-', '')
            const locales = /** @type {Record<string, import('date-fns').Locale>} */ (
                dateFnsLocales
            )
            return locales[key] || locales[this.localeString] || dateFnsLocales.de
        },
        hasTime() {
            return this.momentFormat.includes('HH')
        },
        showClear() {
            return !!(this.config && this.config['showClear'])
        },
        textInputConfig() {
            return {
                format: this.dpFormat,
                pattern: this.parseTypedInput,
            }
        },
    },
    watch: {
        modelValue(v) {
            this.internalDate = this.parseInput(v)
        },
    },
    methods: {
        getLuxonFormat() {
            return ((this.config && this.config['format']) || 'DD.MM.YYYY')
                .replace(/DD/g, 'dd')
                .replace(/YYYY/g, 'yyyy')
        },
        /**
         * Convert Luxon date parts into a local JavaScript date.
         *
         * @param {import('luxon').DateTime} dateTime Source date.
         * @returns {Date} Local date.
         */
        localDateFromParts(dateTime) {
            return new Date(
                dateTime.year,
                dateTime.month - 1,
                dateTime.day,
                dateTime.hour,
                dateTime.minute,
                dateTime.second,
                dateTime.millisecond,
            )
        },
        /**
         * Interpret an input value as a Berlin date-time.
         *
         * @param {unknown} value Raw input value.
         * @returns {import('luxon').DateTime|null} Parsed date-time or null.
         */
        berlinDateTimeFromInput(value) {
            if (!value) return null

            if (value instanceof Date) {
                const local = DateTime.fromJSDate(value)
                return DateTime.fromObject(
                    {
                        year: local.year,
                        month: local.month,
                        day: local.day,
                        hour: local.hour,
                        minute: local.minute,
                        second: local.second,
                        millisecond: local.millisecond,
                    },
                    { zone: 'Europe/Berlin' },
                )
            }

            if (typeof value === 'string') {
                const formatted = DateTime.fromFormat(value, this.getLuxonFormat(), {
                    zone: 'Europe/Berlin',
                    locale: this.localeString,
                })
                if (formatted.isValid) return formatted

                const iso = DateTime.fromISO(value, { zone: 'utc' }).setZone('Europe/Berlin')
                if (iso.isValid) return iso
            }

            return null
        },
        /**
         * Parse a typed date string.
         *
         * @param {unknown} value Raw input value.
         * @returns {Date|null} Parsed date or null.
         */
        parseTypedInput(value) {
            if (typeof value !== 'string') return null

            const parsed = DateTime.fromFormat(value.trim(), this.getLuxonFormat(), {
                zone: 'Europe/Berlin',
                locale: this.localeString,
            })

            return parsed.isValid ? this.localDateFromParts(parsed) : null
        },
        /**
         * Parse an incoming model value.
         *
         * @param {unknown} v Raw model value.
         * @returns {Date|null} Parsed date or null.
         */
        parseInput(v) {
            if (!v) return null
            if (v instanceof Date) return isNaN(v.getTime()) ? null : v
            if (this.isoDate) {
                const berlinTime = this.berlinDateTimeFromInput(v)
                return berlinTime ? this.localDateFromParts(berlinTime) : null
            }
            const parsedInput = this.parseTypedInput(v)
            if (parsedInput) return parsedInput

            if (typeof v === 'string') {
                const iso = DateTime.fromISO(v, { setZone: true })
                if (iso.isValid) {
                    return this.localDateFromParts(iso.setZone('Europe/Berlin'))
                }
            }

            return null
        },
        /**
         * Emit a date selected in the date picker.
         *
         * @param {unknown} date Value emitted by the picker.
         * @returns {void}
         */
        onDateChange(date) {
            const selected = /** @type {Date|null} */ (date)
            if (!selected) {
                this.$emit('update:modelValue', null)
                this.$emit('input', null)
                return
            }
            if (this.isoDate) {
                const berlinTime = this.berlinDateTimeFromInput(selected)
                const formatted = berlinTime
                    ? berlinTime.toFormat(this.getLuxonFormat(), { locale: this.localeString })
                    : null
                this.$emit('update:modelValue', formatted)
                this.$emit('input', berlinTime ? berlinTime.toUTC().toISO() : null)
            } else {
                const formatted = window.moment(selected).format(this.momentFormat)
                this.$emit('update:modelValue', formatted)
                this.$emit('input', formatted)
            }
        },
    },
}
</script>
