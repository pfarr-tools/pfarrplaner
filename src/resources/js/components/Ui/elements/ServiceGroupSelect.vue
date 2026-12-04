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
    <div class="service-group-select">
        <FormSelectize
            :name="name"
            :label="label"
            :help="help"
            :options="serviceGroups"
            :value="myValue"
            multiple
            @input="handleInput"
        />
    </div>
</template>

<script>
import FormSelectize from '../forms/FormSelectize.vue'

/**
 * @typedef {Object} ServiceGroup
 * @property {number|string} id Identifier of the service group.
 * @property {string} [name] Name of the service group.
 */

export default {
    name: 'ServiceGroupSelect',
    components: { FormSelectize },
    props: {
        serviceGroups: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        name: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        label: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        help: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        modelValue: {
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
    },
    emits: ['update:modelValue'],
    data() {
        /** @type {(number|string)[]} */
        const myValue = []
        if (this.modelValue) {
            const selectedGroups = /** @type {ServiceGroup[]} */ (this.modelValue)
            selectedGroups.forEach((item) => {
                myValue.push(item.id)
            })
        }

        return {
            myValue: myValue,
        }
    },
    methods: {
        /**
         * Emit the service groups matching the current selection.
         *
         * @param {(number|string)[]} e Selected group identifiers.
         * @returns {void}
         */
        handleInput(e) {
            /** @type {ServiceGroup[]} */
            const items = []
            const serviceGroups = /** @type {ServiceGroup[]} */ (this.serviceGroups)
            serviceGroups.forEach((group) => {
                if (e.map(String).includes(String(group.id))) items.push(group)
            })
            this.$emit('update:modelValue', items)
        },
    },
}
</script>

<style scoped></style>
