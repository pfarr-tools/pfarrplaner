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
    <div
        :key="tagsUpdated"
        class="tag-select"
    >
        <FormSelectize
            :name="name"
            :label="label"
            :help="help"
            :options="tags"
            :value="myValue"
            :item-renderer="renderOption"
            :option-renderer="renderOption"
            :settings="mySelectizeSettings"
            multiple
            @input="handleInput"
        />
    </div>
</template>

<script>
import FormSelectize from '../forms/FormSelectize.vue'
import { resolveApiClient } from '../apiClient.js'

/**
 * @typedef {Object} Tag
 * @property {number|string} id Identifier of the tag.
 * @property {string} name Name of the tag.
 */

/**
 * Liefert ein leeres Array als Standardwert für Options-Properties.
 *
 * @returns {Array<unknown>} Ein neues, leeres Array.
 */
const emptyArrayDefault = () => []

export default {
    name: 'TagSelect',
    components: { FormSelectize },
    props: {
        tags: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        name: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        label: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        help: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        modelValue: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        return: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
    },
    emits: ['update:modelValue'],
    data() {
        /** @type {(number|string)[]} */
        const myValue = []
        if (this.modelValue) {
            const selectedTags = /** @type {Tag[]} */ (this.modelValue)
            selectedTags.forEach((item) => {
                myValue.push(item.id)
            })
        }

        /** @type {Tag[]} */
        const myTags = /** @type {Tag[]} */ (this.tags)
        const myReturnProperty = this.return || ''

        return {
            myValue: myValue,
            mySelectizeSettings: {
                options: myTags,
                create: this['addTag'],
                render: {
                    option_create: function (
                        /** @type {{input: string}} */ data,
                        /** @type {(value: string) => string} */ escape,
                    ) {
                        return (
                            '<div class="create">Neue Kennzeichnung anlegen: <strong>' +
                            escape(data.input) +
                            '</strong>&hellip;</div>'
                        )
                    },
                },
            },
            myReturnProperty,
            tagsUpdated: 0,
        }
    },
    methods: {
        /**
         * Render the selectize option for a tag.
         *
         * @param {unknown} itemValue Tag to render.
         * @param {unknown} escapeValue HTML escaper.
         * @returns {string} Rendered option markup.
         */
        renderOption(itemValue, escapeValue) {
            const item = /** @type {{name: string}} */ (itemValue)
            const escape = /** @type {(value: string) => string} */ (escapeValue)
            return (
                '<div class="item" style="padding-left: 3px;"><span class="mdi mdi-tag"></span> ' +
                escape(item.name) +
                '</div>'
            )
        },
        /**
         * Emit the tags matching the current selectize selection.
         *
         * @param {(number|string)[]} e Selected tag identifiers.
         * @returns {void}
         */
        handleInput(e) {
            this.myValue = e
            /** @type {unknown[]} */
            const items = []
            const selectedIds = e.map((item) => String(item))
            const tags = /** @type {Tag[]} */ (this.tags)
            tags.forEach((tag) => {
                if (!selectedIds.includes(String(tag.id))) return
                if (!this.myReturnProperty) items.push(tag)
                else items.push(/** @type {Record<string, unknown>} */ (tag)[this.myReturnProperty])
            })
            this.$emit('update:modelValue', items)
        },
        /**
         * Persist a new tag and add it to the current selection.
         *
         * @param {string} e Name entered by the user.
         * @returns {{name: string}} Option representing the new tag.
         */
        addTag(e) {
            resolveApiClient(this.$api)
                .post(route('api.tags.store'), { name: e })
                .then((response) => {
                    this.mySelectizeSettings.options.push(response.data)
                    this.myValue.push(response.data.id)
                    this.tagsUpdated++
                    this.$forceUpdate()
                    this.handleInput(this.myValue)
                })
            return { name: e }
        },
    },
}
</script>

<style scoped></style>
