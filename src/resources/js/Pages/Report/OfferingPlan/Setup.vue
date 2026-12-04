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
    <admin-layout title="Opferplan ausgeben">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="Opferplan ausgeben"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'offeringPlan' })"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <CityLocationFilter
                v-model:city-model-value="myCities"
                v-model:location-model-value="myLocations"
                :cities="filterCities"
                :locations="filterLocations"
                city-label="Opferplan für folgende Kirchengemeinden erstellen"
                location-label="Auf folgende Orte beschränken"
                location-placeholder="Leer lassen für alle Orte"
            />
            <FormDateRangePicker
                v-model:from="myStart"
                v-model:to="myEnd"
                label="Zeitraum"
                iso-date
            />
            <br />
            <FormCheck
                v-model="myIncludeOfferingCounters"
                name="includeOfferingCounters"
                label="Opferzähler mit ausgeben"
            />
            <FormCheck
                v-model="myHighlightEmpty"
                name="highlightEmpty"
                label="Fehlende Einträge hervorheben"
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
import { submitReportForm } from '../../../helpers/submitReportForm'

/** @typedef {string | number} FilterValue */
/** @typedef {{ id?: FilterValue, city_id?: FilterValue, [key: string]: unknown }} FilterLocation */

/**
 * Liefert ein leeres Array als Standardwert für Options-Properties.
 *
 * @returns {Array<unknown>} Ein neues, leeres Array.
 */
const emptyArrayDefault = () => []

export default {
    name: 'Setup',
    components: { CityLocationFilter, FormCheck, FormDateRangePicker, FormCsrfToken, SaveButton },
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        locations: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
    },
    data() {
        const reportYear = moment().startOf('year')
        if (moment().month() >= 6) reportYear.add(1, 'year')
        const firstCity = /** @type {{ id: FilterValue } | undefined} */ (this.cities[0])

        return {
            myCities: firstCity ? [firstCity.id] : null,
            myLocations: [],
            myStart: reportYear.clone(),
            myEnd: reportYear.clone().endOf('year'),
            myIncludeOfferingCounters: false,
            myHighlightEmpty: false,
        }
    },
    computed: {
        /**
         * Stellt die Städte in der vom Filter erwarteten Form bereit.
         *
         * @returns {FilterValue[]} Städte des Filters.
         */
        filterCities() {
            return /** @type {FilterValue[]} */ (this.cities)
        },
        /**
         * Stellt die Orte in der vom Filter erwarteten Form bereit.
         *
         * @returns {FilterLocation[]} Orte des Filters.
         */
        filterLocations() {
            return /** @type {FilterLocation[]} */ (this.locations)
        },
    },
    methods: {
        /** Submit the offering plan with the selected date range and filters. */
        renderReport() {
            submitReportForm(route('reports.render', { report: 'offeringPlan' }), {
                cities: this.myCities,
                locations: this.myLocations,
                start: this.myStart,
                end: this.myEnd,
                includeOfferingCounters: this.myIncludeOfferingCounters,
                highlightEmpty: this.myHighlightEmpty,
            })
        },
    },
}
</script>

<style scoped></style>
