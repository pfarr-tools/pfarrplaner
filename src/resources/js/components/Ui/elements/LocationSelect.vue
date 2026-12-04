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
        :label="label"
        :help="help"
        :name="name"
    >
        <Multiselect
            :id="myId + 'Input'"
            v-model="myValue"
            :options="groupedOptions"
            value-prop="id"
            label="name"
            track-by="name"
            :mode="multiple ? 'tags' : 'single'"
            :groups="true"
            group-label="label"
            group-options="options"
            :searchable="true"
            :create-option="true"
            :placeholder="placeholder || ''"
            @change="locationChanged"
        />
    </FormGroup>
</template>

<script>
import FormGroup from '../forms/FormGroup.vue'
import Multiselect from '@vueform/multiselect'
import '@vueform/multiselect/themes/default.css'
import { uid } from '../../../libraries/uid'

/**
 * @typedef {Object} Location
 * @property {number|string} id Identifier of the location.
 * @property {string} [name] Name of the location.
 * @property {{name?: string}} [city] City the location belongs to.
 *
 * @typedef {number|string|null|Array<number|string>} LocationValue
 */

export default {
    name: 'LocationSelect',
    components: { FormGroup, Multiselect },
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
        name: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        modelValue: {
            type: null,
            default: undefined,
        },
        value: {
            type: null,
            default: null,
        },
        help: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        placeholder: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        locations: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Ohne übergebene Orte steht keine Auswahl zur Verfügung. */
            default: () => [],
        },
        error: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        useInput: Boolean,
        returnObject: Boolean,
        multiple: Boolean,
    },
    emits: ['input', 'update:modelValue', 'set-location'],
    data() {
        const initVal = this.modelValue !== undefined ? this.modelValue : this.value
        /** @type {LocationValue} */
        let myValue = this.multiple ? [] : null

        if (initVal !== null && initVal !== undefined) {
            if (this.multiple && Array.isArray(initVal)) {
                myValue = initVal.map((item) => (typeof item === 'object' ? item.id : item))
            } else if (typeof initVal === 'object') {
                myValue = initVal.id
            } else {
                myValue = initVal
            }
        }

        return {
            myId: this.id || '',
            myValue,
        }
    },
    computed: {
        groupedOptions() {
            /** @type {Record<string, Location[]>} */
            const cityGroups = {}
            const locations = /** @type {Location[]} */ (this.locations || [])
            locations.forEach((item) => {
                const cityName = item.city?.name || ''
                if (!cityGroups[cityName]) cityGroups[cityName] = []
                cityGroups[cityName].push(item)
            })

            /** @type {Array<{label: string, options: Array<{id: number|string, name?: string}>}>} */
            const groupedOptions = Object.keys(cityGroups).map((cityName) => ({
                label: cityName,
                options: cityGroups[cityName] ?? [],
            }))

            /** @type {Array<{id: number|string, name?: string}>} */
            const freiOptions = []
            const currentValues = this.multiple
                ? Array.isArray(this.myValue)
                    ? this.myValue
                    : []
                : [this.myValue]
            currentValues.forEach((value) => {
                if (
                    value !== null &&
                    value !== undefined &&
                    String(value).trim() !== '' &&
                    isNaN(Number(value))
                ) {
                    const freeText = /** @type {string} */ (/** @type {unknown} */ (value))
                    freiOptions.push({ id: freeText, name: freeText })
                }
            })

            groupedOptions.push({ label: 'Freie Ortsangabe', options: freiOptions })

            return groupedOptions
        },
    },
    watch: {
        value(newVal) {
            this.myValue = this.normalizeValue(newVal)
        },
        modelValue(newVal) {
            this.myValue = this.normalizeValue(newVal)
        },
    },
    mounted() {
        if (this.myId === '') this.myId = uid()
    },
    methods: {
        /**
         * Normalize an incoming model value to ids.
         *
         * @param {unknown} value Raw model value.
         * @returns {LocationValue} Normalized value.
         */
        normalizeValue(value) {
            if (this.multiple) {
                if (Array.isArray(value))
                    return value.map((item) =>
                        typeof item === 'object' && item !== null
                            ? /** @type {{id: number|string}} */ (item).id
                            : /** @type {number|string} */ (item),
                    )
                return []
            }
            if (value !== null && value !== undefined && typeof value === 'object')
                return /** @type {{id: number|string}} */ (value).id
            return /** @type {LocationValue} */ (value ?? null)
        },

        /**
         * Called by Multiselect @change. newVal is the value-prop value ('id').
         * @param {LocationValue} newVal
         */
        locationChanged(newVal) {
            if (newVal === null || newVal === undefined) {
                this.sendEvent(null)
                return
            }

            if (this.multiple && Array.isArray(newVal)) {
                this.sendEvent(newVal)
                return
            }

            if (this.returnObject) {
                if (!isNaN(Number(newVal)) && newVal !== '') {
                    const found = /** @type {Location[]} */ (this.locations || []).find(
                        (loc) => Number(loc.id) === Number(newVal),
                    )
                    this.sendEvent(found || newVal)
                } else {
                    // freetext string
                    this.sendEvent(String(newVal))
                }
            } else {
                this.sendEvent(newVal)
            }
        },

        /**
         * Emit the selected location to the configured listeners.
         *
         * @param {Location|LocationValue} found Selected location.
         * @returns {void}
         */
        sendEvent(found) {
            if (this.useInput) {
                this.$emit('input', found)
                this.$emit('update:modelValue', found)
            } else {
                this.$emit('set-location', found)
            }
        },
    },
}
</script>

<style scoped></style>
