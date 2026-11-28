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
        <form-selectize
            :label="label"
            :help="help"
            :multiple="multiple"
            :name="name"
            title-key="title"
            :options="myItems"
            :settings="mySelectizeSettings"
            :item-renderer="renderItem"
            :option-renderer="renderItem"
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

export default {
    name: 'SeatSelect',
    emits: ['update:modelValue'],
    components: { FormSelectize },
    props: ['location', 'label', 'help', 'multiple', 'name', 'excludeSections', 'modelValue'],
    computed: {
        /**
         * Selectable seats derived from the location seating plan.
         *
         * @returns {SeatItem[]}
         */
        myItems() {
            /** @type {SeatItem[]} */
            var items = []
            if (!this.excludedSections) this.excludedSections = []
            const excluded = /** @type {unknown[]} */ (this.excludedSections)
            const location = /** @type {{seating_sections: SeatingSection[]}} */ (this.location)
            location.seating_sections.forEach((section) => {
                if (!excluded.includes(section)) {
                    var sectionColor = section.color ? section.color : '#efefef'
                    section.seating_rows.forEach((row) => {
                        var icon = Number(row.seats) > 1 ? 'couch' : 'chair'
                        items.push({
                            id: row.title,
                            title: row.title,
                            section: section.title,
                            seats: row.seats,
                            icon: icon,
                            color: row.color ? row.color : sectionColor,
                        })
                        if (row.split) {
                            var splitFactor = row.split
                            var chrVal = 64
                            splitFactor.split(',').forEach((factor) => {
                                var title = row.title + String.fromCharCode(++chrVal)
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
    data() {
        /** @type {string[]} */
        var myValue = this.modelValue ? String(this.modelValue).split(',') : []
        myValue.forEach((value, key) => {
            if (
                (isNaN(Number(value)) && value.length == 2) ||
                (!isNaN(Number(value)) && value.length == 1)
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
    methods: {
        /**
         * Render a seat option for selectize.
         *
         * @param {SeatItem} item Seat to render.
         * @param {(value: string) => string} escape HTML escaper.
         * @returns {string} Rendered option markup.
         */
        renderItem(item, escape) {
            var icon = ''
            if (item.icon == 'couch') {
                icon = '<span class="mdi mdi-sofa"></span>'
            } else {
                for (var i = 0; i < Number(item.seats); i++) {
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
