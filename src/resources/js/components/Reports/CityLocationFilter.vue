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
    <div>
        <FormSelectize
            v-model="myCities"
            :name="cityFieldName"
            :label="cityLabel"
            :options="cities"
            :multiple="multipleCities"
        />
        <LocationSelect
            :key="locationSelectKey"
            v-model="myLocations"
            :name="locationFieldName"
            :label="locationLabel"
            :placeholder="locationPlaceholder"
            :locations="filteredLocations"
            :multiple="multipleLocations"
            use-input
        />
    </div>
</template>

<script>
import FormSelectize from '../Ui/forms/FormSelectize.vue'
import LocationSelect from '../Ui/elements/LocationSelect.vue'

/** @typedef {string | number} FilterValue */
/** @typedef {{ id?: FilterValue, city_id?: FilterValue, [key: string]: unknown }} FilterLocation */

/**
 * Normalisiert einen Einzelwert oder eine Liste zu einem Array.
 *
 * @param {unknown} value Rohe Auswahl.
 * @returns {FilterValue[]} Array der ausgewählten Kennungen.
 */
function toFilterArray(value) {
    if (Array.isArray(value)) return /** @type {FilterValue[]} */ ([...value])
    if (value === null || value === undefined || value === '') return []
    return /** @type {FilterValue[]} */ ([value])
}

export default {
    name: 'CityLocationFilter',
    components: { LocationSelect, FormSelectize },
    props: {
        cities: {
            /** @type {import('vue').PropType<FilterValue[]>} */
            type: Array,
            required: true,
        },
        locations: {
            /** @type {import('vue').PropType<FilterLocation[]>} */
            type: Array,
            required: true,
        },
        cityModelValue: {
            type: null,
            default: null,
        },
        locationModelValue: {
            type: null,
            default: null,
        },
        cityFieldName: {
            type: String,
            default: 'cities[]',
        },
        locationFieldName: {
            type: String,
            default: 'locations[]',
        },
        cityLabel: {
            type: String,
            default: 'Kirchengemeinden',
        },
        locationLabel: {
            type: String,
            default: 'Orte',
        },
        locationPlaceholder: {
            type: String,
            default: 'Leer lassen für alle Orte',
        },
        multipleCities: {
            type: Boolean,
            default: true,
        },
        multipleLocations: {
            type: Boolean,
            default: true,
        },
    },
    emits: ['update:cityModelValue', 'update:locationModelValue'],
    data() {
        return {
            myCities: /** @type {FilterValue[]} */ (toFilterArray(this.cityModelValue)),
            myLocations: /** @type {FilterValue[]} */ (toFilterArray(this.locationModelValue)),
        }
    },
    computed: {
        selectedCityIds() {
            return this.normalizeToArray(this.myCities)
                .map((item) => parseInt(String(item), 10))
                .filter((item) => !isNaN(item))
        },
        filteredLocations() {
            if (!this.selectedCityIds.length) return []
            return (this.locations || []).filter((location) =>
                this.selectedCityIds.includes(parseInt(String(location.city_id), 10)),
            )
        },
        filteredLocationIds() {
            return this.filteredLocations
                .map((location) => parseInt(String(location.id), 10))
                .filter((id) => !isNaN(id))
        },
        locationSelectKey() {
            return `${this.selectedCityIds.join('-')}::${this.filteredLocationIds.join('-')}`
        },
    },
    watch: {
        myCities: {
            deep: true,
            handler(newVal) {
                this.pruneLocations()
                const normalizedValue = this.normalizeToArray(newVal)

                if (
                    !this.areArraysEqual(
                        normalizedValue,
                        this.normalizeToArray(this.cityModelValue),
                    )
                ) {
                    this.$emit('update:cityModelValue', normalizedValue)
                }
            },
        },
        myLocations: {
            deep: true,
            handler(newVal) {
                const normalizedValue = this.normalizeToArray(newVal)

                if (
                    !this.areArraysEqual(
                        normalizedValue,
                        this.normalizeToArray(this.locationModelValue),
                    )
                ) {
                    this.$emit('update:locationModelValue', normalizedValue)
                }
            },
        },
        cityModelValue(newVal) {
            const normalizedValue = this.normalizeToArray(newVal)

            if (!this.areArraysEqual(this.normalizeToArray(this.myCities), normalizedValue)) {
                this.myCities = normalizedValue
            }
        },
        locationModelValue(newVal) {
            const normalizedValue = this.normalizeToArray(newVal)

            if (!this.areArraysEqual(this.normalizeToArray(this.myLocations), normalizedValue)) {
                this.myLocations = normalizedValue
            }
        },
    },
    methods: {
        /**
         * Normalisiert einen Einzelwert oder eine Liste zu einem Array.
         *
         * @param {unknown} value Rohe Auswahl.
         * @returns {FilterValue[]} Array der ausgewählten Kennungen.
         */
        normalizeToArray(value) {
            return toFilterArray(value)
        },
        /**
         * Vergleicht zwei Auswahllisten elementweise.
         *
         * @param {unknown[]} left Erste Liste.
         * @param {unknown[]} right Zweite Liste.
         * @returns {boolean} Ob beide Listen gleich sind.
         */
        areArraysEqual(left, right) {
            if (left.length !== right.length) return false

            return left.every((item, index) => item === right[index])
        },
        pruneLocations() {
            const prunedLocations = this.normalizeToArray(this.myLocations).filter((locationId) => {
                return this.filteredLocationIds.includes(parseInt(String(locationId), 10))
            })

            if (!this.areArraysEqual(this.normalizeToArray(this.myLocations), prunedLocations)) {
                this.myLocations = prunedLocations
            }
        },
    },
}
</script>

<style scoped></style>
