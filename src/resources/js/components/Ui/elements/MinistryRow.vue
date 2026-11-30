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
    <div class="row">
        <div class="col-md-6">
            <Multiselect
                v-model="myDescription"
                :options="ministryOptions"
                :create-option="true"
                :searchable="true"
                :allow-absent="true"
                mode="single"
                locale="de"
                :no-results-text="{ de: 'Keine Ergebnisse gefunden', en: 'No results found' }"
                :no-options-text="{ de: 'Die Liste ist leer', en: 'The list is empty' }"
            />
        </div>
        <div class="col-md-5">
            <PeopleSelect
                v-model="myMembers"
                :name="'ministries[' + index + ']' + '[people][]'"
                :teams="teams"
                :people="people"
                :include-teams-from-city="includeTeamsFromCity"
                :city="city"
                @input="changed"
                @count="$emit('count')"
            />
        </div>
        <div class="col-md-1 text-end">
            <button
                class="btn btn-danger btn-sm"
                title="Reihe entfernen"
                @click.prevent="deleteRow()"
            >
                <span class="mdi mdi-delete" />
            </button>
        </div>
    </div>
</template>

<script>
import Multiselect from '@vueform/multiselect'
import '@vueform/multiselect/themes/default.css'
import PeopleSelect from './PeopleSelect.vue'

/**
 * @typedef {Object} Ministry
 * @property {string} category Category of the ministry.
 */

export default {
    name: 'MinistryRow',
    components: { PeopleSelect, Multiselect },
    props: {
        title: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        members: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        people: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        index: {
            type: Number,
            default: null,
        },
        ministries: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        modelValue: {
            type: null,
            default: null,
        },
        value: {
            type: Object,
            default: null,
        },
        includeTeamsFromCity: {
            type: Object,
            default: null,
        },
        teams: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        city: {
            type: Object,
            default: null,
        },
    },
    emits: ['input', 'update:modelValue', 'count', 'delete'],
    data() {
        /** @type {Ministry[]} */
        const myMinistries = []
        const defaults = ['P', 'O', 'M', 'A']
        const ministries = /** @type {Ministry[]} */ (this.ministries || [])
        ministries.forEach(function (ministry) {
            if (!defaults.includes(ministry.category)) {
                myMinistries.push(ministry)
            }
        })
        return {
            myDescription: this.title && this.title !== 'test' ? this.title : '',
            myMinistries: myMinistries,
            myMembers: this.members,
            store: /** @type {Record<string, unknown>} */ (
                this.modelValue !== undefined ? this.modelValue : this.value
            ),
        }
    },
    computed: {
        ministryOptions() {
            return this.myMinistries.map((m) => m.category)
        },
    },
    watch: {
        myDescription: {
            /**
             * Called when ministry description changes
             * @param {string} newVal New ministry description.
             * @param {string} oldVal Previous ministry description.
             * @returns {void}
             */
            handler: function (newVal, oldVal) {
                this.store[newVal] = this.store[oldVal]
                delete this.store[oldVal]
                this.$emit('input', this.store)
                this.$emit('update:modelValue', this.store)
            },
        },
    },
    methods: {
        /**
         * Called when ministry assignment changes
         * @param {unknown} newVal Array with all assigned people ids.
         * @returns {void}
         */
        changed(newVal) {
            this.store[this.myDescription] = newVal
            this.$emit('input', this.store)
            this.$emit('update:modelValue', this.store)
        },
        deleteRow() {
            this.$emit('delete', this.myDescription)
        },
    },
}
</script>

<style scoped></style>
