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
    <div class="form-inline align-items-center">
        <label :for="selectId">Zeige</label>
        <select
            :id="selectId"
            :value="dsShowEntries"
            class="form-control me-1 ms-1"
            aria-label="Anzahl der angezeigten Datensätze"
            @change="change"
        >
            <option
                v-for="option in dsShowEntriesLovs"
                :key="option.value"
                :value="option.value"
            >
                {{ option.text }}
            </option>
        </select>
        <label>Datensätze</label>
    </div>
</template>

<script>
import { inject } from 'vue'

/**
 * @typedef {Object} ShowEntriesOption
 * @property {number|string} value Number of entries represented by the option.
 * @property {number|string} text Displayed label of the option.
 */

export default {
    props: {
        dsShowEntries: {
            /** @type { import('vue').PropType<number | null> } */
            type: Number,
            default: 10,
        },
        dsShowEntriesLovs: {
            /** @type {import('vue').PropType<ShowEntriesOption[]>} */
            type: Array,
            /**
             * Liefert die voreingestellten Seitengrößen.
             */
            default: () => [
                { value: 5, text: 5 },
                { value: 10, text: 10 },
                { value: 25, text: 25 },
                { value: 50, text: 50 },
                { value: 100, text: 100 },
            ],
        },
    },
    emits: ['changed'],
    setup() {
        return {
            showEntries: /** @type {(count: number) => void} */ (inject('showEntries', () => {})),
        }
    },
    computed: {
        selectId() {
            return 'dataset-show-entries'
        },
    },
    created() {
        this.showEntries(Number(this.dsShowEntries))
    },
    methods: {
        /**
         * Propagate the selected number of displayed entries.
         *
         * @param {Event} e Change event of the entries select.
         * @returns {void}
         */
        change(e) {
            const value = Number(/** @type {HTMLSelectElement} */ (e.target).value)
            this.$emit('changed', value)
            this.showEntries(value)
        },
    },
}
</script>

<style scoped>
.form-control {
    display: inline-block;
    width: auto !important;
}
</style>
