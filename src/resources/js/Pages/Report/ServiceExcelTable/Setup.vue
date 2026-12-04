<!--
  - Pfarrplaner
  -
  - @package Pfarrplaner
  - @author Christoph Fischer <chris@toph.de>
  - @copyright (c) Christoph Fischer, https://christoph-fischer.org
  - @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
  - @link https://github.com/pfarr-tools/pfarrplaner
  - @version git: $Id$
  -->

<template>
    <admin-layout title="Excel-Tabelle der Gottesdienste erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="Excel-Tabelle der Gottesdienste erstellen"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'serviceExcelTable' })"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <CityLocationFilter
                v-model:city-model-value="myCities"
                v-model:location-model-value="myLocations"
                :cities="filterCities"
                :locations="filterLocations"
                city-label="Tabelle für folgende Kirchengemeinden erstellen"
                location-label="Auf folgende Orte beschränken"
                location-placeholder="Leer lassen für alle Orte"
            />
            <FormDateRangePicker
                v-model:from="myStart"
                v-model:to="myEnd"
                label="Zeitraum"
                name-from="start"
                name-to="end"
                iso-date
            />
            <FormSelectize
                v-model="myMinistries"
                name="ministries[]"
                label="Folgende weiteren Dienste mit einschließen"
                :options="ministries"
                multiple
            />
            <FormCheck
                v-model="myReadableHeaders"
                name="readable_headers"
                label="Lesbare Überschriften"
            />
            <FormCheck
                v-model="myServicesOnly"
                name="services_only"
                label="Nur Gottesdienste"
            />
        </form>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormCsrfToken from '../../../components/Ui/forms/FormCsrfToken.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'
import FormDateRangePicker from '../../../components/Ui/forms/FormDateRangePicker.vue'
import CityLocationFilter from '../../../components/Reports/CityLocationFilter.vue'
import { submitReportForm } from '../../../helpers/submitReportForm'

/** @typedef {string | number} FilterValue */
/** @typedef {{ id?: FilterValue, city_id?: FilterValue, [key: string]: unknown }} FilterLocation */
/** @typedef {{ id: FilterValue, [key: string]: unknown }} CityRecord */

export default {
    name: 'Setup',
    components: {
        CityLocationFilter,
        FormCheck,
        FormCsrfToken,
        FormDateRangePicker,
        FormSelectize,
        SaveButton,
    },
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        locations: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        ministries: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        savedMinistries: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        readableHeaders: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        servicesOnly: {
            type: Boolean,
            default: false,
        },
        start: {
            type: String,
            default: '',
        },
        end: {
            type: String,
            default: '',
        },
    },
    data() {
        const cities = /** @type {CityRecord[]} */ (/** @type {unknown} */ (this.cities))
        const firstCityId = cities[0]?.id

        return {
            myMinistries: this.savedMinistries || [],
            myCities: firstCityId === undefined ? [] : [firstCityId],
            myLocations: [],
            myReadableHeaders: this.readableHeaders || 0,
            myServicesOnly: this.servicesOnly ?? 1,
            myStart: this.start,
            myEnd: this.end,
        }
    },
    computed: {
        /**
         * Liefert die Kirchengemeinden in der von CityLocationFilter erwarteten Struktur.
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
            submitReportForm(route('reports.render', { report: 'serviceExcelTable' }), {
                cities: this.myCities,
                locations: this.myLocations,
                start: this.myStart,
                end: this.myEnd,
                ministries: this.myMinistries,
                readable_headers: this.myReadableHeaders,
                services_only: this.myServicesOnly,
            })
        },
    },
}
</script>
