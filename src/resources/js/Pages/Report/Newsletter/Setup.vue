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
    <admin-layout title="Gottesdienstliste für den Newsletter erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="Newsletter erstellen"
                @click="renderReport"
            />
        </template>
        <form
            ref="myForm"
            method="post"
            :action="route('reports.render', { report: 'newsletter' })"
        >
            <FormCsrfToken />
            <CityLocationFilter
                v-model:city-model-value="myForm.cities"
                v-model:location-model-value="myForm.locations"
                :cities="filterCities"
                :locations="filterLocations"
                city-label="Newsletter für folgende Kirchengemeinden erstellen"
                location-label="Auf folgende Orte beschränken"
                location-placeholder="Leer lassen für alle Orte"
            />
            <FormCheck
                v-model="myForm.includeWeeklyVerse"
                name="includeWeeklyVerse"
                label="Wochenspruch mit aufnehmen."
            />
            <FormDateRangePicker
                v-model:from="myForm.start"
                v-model:to="myForm.end"
                label="Gottesdienste von"
                iso-date
            />
        </form>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormCsrfToken from '../../../components/Ui/forms/FormCsrfToken.vue'
import FormDateRangePicker from '../../../components/Ui/forms/FormDateRangePicker.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'
import CityLocationFilter from '../../../components/Reports/CityLocationFilter.vue'

/** @typedef {string | number} FilterValue */
/** @typedef {{ id?: FilterValue, city_id?: FilterValue, [key: string]: unknown }} FilterLocation */
/** @typedef {{ id: FilterValue, [key: string]: unknown }} CityRecord */

export default {
    name: 'Setup',
    components: { CityLocationFilter, FormCheck, FormDateRangePicker, FormCsrfToken, SaveButton },
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        locations: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
    },
    data() {
        const myStart = moment()
        const myEnd = moment().add(7, 'days')
        const cities = /** @type {CityRecord[]} */ (/** @type {unknown} */ (this.cities))
        const firstCityId = cities[0]?.id

        return {
            myForm: {
                cities: firstCityId === undefined ? null : [firstCityId],
                locations: [],
                start: myStart,
                end: myEnd,
                includeWeeklyVerse: false,
            },
        }
    },
    computed: {
        /**
         * Liefert die Gemeinden in der von CityLocationFilter erwarteten Struktur.
         *
         * @returns {FilterValue[]} Kennungen der Kirchengemeinden.
         */
        filterCities() {
            return /** @type {FilterValue[]} */ (/** @type {unknown} */ (this.cities))
        },
        /**
         * Liefert die Orte in der von CityLocationFilter erwarteten Struktur.
         *
         * @returns {FilterLocation[]} Orte der Auswahl.
         */
        filterLocations() {
            return /** @type {FilterLocation[]} */ (/** @type {unknown} */ (this.locations))
        },
    },
    methods: {
        renderReport() {
            this.$inertia.post(
                route('reports.render', { report: 'newsletter' }),
                /** @type {import('@inertiajs/core').RequestPayload} */ (
                    /** @type {unknown} */ (this.myForm)
                ),
            )
        },
    },
}
</script>

<style scoped></style>
