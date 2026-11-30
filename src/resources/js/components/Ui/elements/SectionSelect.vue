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
    <div class="section-select">
        <FormSelectize
            :value="myValue"
            :label="label"
            :help="help"
            :name="name"
            :options="myItems"
            :settings="mySelectizeSettings"
            title-key="title"
            :id-key="myValueKey"
            :multiple="multiple"
            @input="handleInput"
        />
    </div>
</template>

<script>
import FormSelectize from '../forms/FormSelectize.vue'
export default {
    name: 'SectionSelect',
    components: { FormSelectize },
    props: {
        location: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        modelValue: {
            type: null,
            default: null,
        },
        label: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        help: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        name: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        multiple: {
            /** @type { import('vue').PropType<boolean> } */
            type: Boolean,
            default: false,
        },
        valueKey: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
    },
    emits: ['update:modelValue', 'input'],
    data() {
        return {
            myLocation: this.location,
            mySelectizeSettings: {
                labelField: 'title',
                valueField: this.valueKey || 'title',
                searchField: ['title'],
            },
            myValue: this.multiple
                ? typeof this.modelValue === 'string'
                    ? this.modelValue.split(',')
                    : []
                : this.modelValue,
            myValueKey: this.valueKey || 'title',
        }
    },
    computed: {
        /**
         * Liefert die Sitzbereiche des Ortes als Liste.
         *
         * @returns {unknown[]} Sitzbereiche des Ortes.
         */
        myItems() {
            const sections = this.myLocation['seating_sections']
            return Array.isArray(sections) ? sections : []
        },
    },
    methods: {
        /**
         * Emit the selected section identifiers.
         *
         * @param {string|string[]} e Selected value from selectize.
         * @returns {void}
         */
        handleInput(e) {
            const val = Array.isArray(e) ? e.join(',') : e
            this.$emit('update:modelValue', val)
            this.$emit('input', val)
        },
    },
}
</script>

<style scoped></style>
