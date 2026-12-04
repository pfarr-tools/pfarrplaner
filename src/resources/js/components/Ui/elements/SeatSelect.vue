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
    <div class="seat-select">
        <FormSelectize
            :label="label"
            :help="help"
            :multiple="multiple"
            :name="name"
            title-key="title"
            :options="myItems"
            :settings="mySelectizeSettings"
            :item-renderer="renderItemForSelectize"
            :option-renderer="renderItemForSelectize"
            :value="myValue"
            @input="handleInput"
        />
    </div>
</template>

<script>
import FormSelectize from '../forms/FormSelectize.vue'

/**
 * @typedef {Object} SeatingRow
 * @property {string} title Label of the row.
 * @property {number|string} seats Number of seats.
 * @property {string} [color] Row-specific colour.
 * @property {string} [split] Comma separated split factors.
 *
 * @typedef {Object} SeatingSection
 * @property {string} title Label of the section.
 * @property {string} [color] Section-specific colour.
 * @property {SeatingRow[]} seating_rows Rows of the section.
 *
 * @typedef {Object} SeatItem
 * @property {string} id Identifier used as the select value.
 * @property {string} title Displayed label.
 * @property {string} section Name of the section.
 * @property {number|string} seats Number of seats.
 * @property {string} icon Icon class for rendering.
 * @property {string} color Colour of the seat.
 */

/**
 * Liefert ein leeres Array als Standardwert für Options-Properties.
 *
 * @returns {Array<unknown>} Ein neues, leeres Array.
 */
const emptyArrayDefault = () => []

/**
 * Liefert ein leeres Objekt als Standardwert für Options-Properties.
 *
 * @returns {Object} Ein neues, leeres Objekt.
 */
const emptyObjectDefault = () => ({})

export default {
    name: 'SeatSelect',
    components: { FormSelectize },
    props: {
        location: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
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
        multiple: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
        name: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        excludeSections: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        modelValue: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
    },
    emits: ['update:modelValue'],
    data() {
        /** @type {string[]} */
        const myValue = this.modelValue ? String(this.modelValue).split(',') : []
        myValue.forEach((value, key) => {
            if (
                (isNaN(Number(value)) && value.length === 2) ||
                (!isNaN(Number(value)) && value.length === 1)
            ) {
                myValue[key] = '0' + value
            }
        })
        return {
            myLocation: this.location,
            mySelectizeSettings: {
                labelField: 'title',
                valueField: 'title',
                searchField: ['title', 'section'],
            },
            excludedSections: this.excludeSections,
            myValue: myValue,
        }
    },
    computed: {
        /**
         * Selectable seats derived from the location seating plan.
         *
         * @returns {SeatItem[]}
         */
        myItems() {
            /** @type {SeatItem[]} */
            const items = []
            const excluded = /** @type {unknown[]} */ (this.excludedSections || [])
            const location = /** @type {{seating_sections: SeatingSection[]}} */ (this.location)
            location.seating_sections.forEach((section) => {
                if (!excluded.includes(section)) {
                    const sectionColor = section.color ? section.color : '#efefef'
                    section.seating_rows.forEach((row) => {
                        const icon = Number(row.seats) > 1 ? 'couch' : 'chair'
                        items.push({
                            id: row.title,
                            title: row.title,
                            section: section.title,
                            seats: row.seats,
                            icon: icon,
                            color: row.color ? row.color : sectionColor,
                        })
                        if (row.split) {
                            const splitFactor = row.split
                            let chrVal = 64
                            splitFactor.split(',').forEach((factor) => {
                                const title = row.title + String.fromCharCode(++chrVal)
                                items.push({
                                    id: title,
                                    title: title,
                                    section: section.title,
                                    seats: factor,
                                    icon: 'chair',
                                    color: row.color ? row.color : sectionColor,
                                })
                            })
                        }
                    })
                }
            })
            return items
        },
    },
    methods: {
        /**
         * Render a seat option for selectize.
         *
         * @param {SeatItem} item Seat to render.
         * @param {(value: string) => string} escape HTML escaper.
         * @returns {string} Rendered option markup.
         */
        renderItem(item, escape) {
            let icon = ''
            if (item.icon === 'couch') {
                icon = '<span class="mdi mdi-sofa"></span>'
            } else {
                for (let i = 0; i < Number(item.seats); i++) {
                    icon += '<span class="mdi mdi-sofa-single"></span>'
                }
            }
            return (
                '<div class="item" style="padding-left: 3px; background-color: ' +
                item.color +
                '"><div>' +
                icon +
                ' ' +
                escape(item.title) +
                '</div><span style="font-size: .7em;">' +
                escape(item.section) +
                ' &middot; ' +
                escape(item.seats.toString()) +
                (Number(item.seats) > 1 ? ' Plätze' : ' Platz') +
                '</span></div>'
            )
        },
        /**
         * Stellt den Sitzplatz-Renderer mit der von FormSelectize erwarteten Signatur bereit.
         *
         * @param {...unknown} args Von Selectize übergebene Argumente.
         * @returns {unknown} Gerendertes Options-Markup.
         */
        renderItemForSelectize(...args) {
            const [item, escape] = /** @type {[SeatItem, (value: string) => string]} */ (args)
            return this.renderItem(item, escape)
        },
        /**
         * Emit the selected seats as a comma separated string.
         *
         * @param {string[]} e Selected seat identifiers.
         * @returns {void}
         */
        handleInput(e) {
            this.$emit('update:modelValue', e.join(','))
        },
    },
}
</script>

<style scoped></style>
