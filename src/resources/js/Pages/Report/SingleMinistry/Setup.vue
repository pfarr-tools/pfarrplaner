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
    <admin-layout title="Dienstplan für einzelne Dienste erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="Dienstplan für einzelne Dienste erstellen"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'singleMinistry' })"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <CityLocationFilter
                v-model:city-model-value="myCities"
                v-model:location-model-value="myLocations"
                :cities="filterCities"
                :locations="filterLocations"
                city-label="Plan für folgende Kirchengemeinden erstellen"
                location-label="Auf folgende Orte beschränken"
                location-placeholder="Leer lassen für alle Orte"
            />
            <FormSelectize
                v-model="mySelectedMinistries"
                name="ministries[]"
                label="Dienste"
                :options="myMinistries"
                multiple
            />
            <FormDateRangePicker
                v-model:from="myStart"
                v-model:to="myEnd"
                label="Gottesdienste von"
                iso-date
            />
            <FormRadioGroup
                v-model="myFileFormat"
                name="file_format"
                label="Dateiformat"
                :items="{
                    pdf: 'PDF-Datei',
                    xlsx: 'Microsoft Excel-Tabelle',
                }"
            />
            <FormCheck
                v-model="includeHeader"
                name="includeHeader"
                label="Überschriftenblock mit ausgeben"
            />
        </form>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormCsrfToken from '../../../components/Ui/forms/FormCsrfToken.vue'
import FormDateRangePicker from '../../../components/Ui/forms/FormDateRangePicker.vue'
import FormRadioGroup from '../../../components/Ui/forms/FormRadioGroup.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'
import CityLocationFilter from '../../../components/Reports/CityLocationFilter.vue'
import { submitReportForm } from '../../../helpers/submitReportForm'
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

/** @typedef {string | number} FilterValue */
/** @typedef {{ id?: FilterValue, city_id?: FilterValue, [key: string]: unknown }} FilterLocation */
/** @typedef {{ id: FilterValue, [key: string]: unknown }} CityOption */

export default {
    name: 'Setup',
    components: {
        CityLocationFilter,
        FormCheck,
        FormRadioGroup,
        FormDateRangePicker,
        FormCsrfToken,
        FormSelectize,
        SaveButton,
    },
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
        ministries: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
    },
    data() {
        const myMinistries = []
        for (const key in this.ministries) {
            myMinistries.push({ id: key, name: this.ministries[key] })
        }

        const cities = /** @type {CityOption[]} */ (/** @type {unknown} */ (this.cities))

        const pageProps = /** @type {import('../../Inputs/Types/PageTypes').PageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )

        return {
            myUser: pageProps.currentUser.data.id,
            myStart: moment(),
            myEnd: moment().endOf('year'),
            myMinistries,
            mySelectedMinistries: ['P'],
            myCities: cities.length > 0 && cities[0] ? [cities[0].id] : [],
            myLocations: [],
            myFileFormat: 'pdf',
            includeHeader: true,
        }
    },
    computed: {
        /**
         * Liefert die Kirchengemeinden in der vom Filter erwarteten Struktur.
         *
         * @returns {FilterValue[]} Kennungen der Kirchengemeinden.
         */
        filterCities() {
            return /** @type {FilterValue[]} */ (/** @type {unknown} */ (this.cities))
        },
        /**
         * Liefert die Orte in der vom Filter erwarteten Struktur.
         *
         * @returns {FilterLocation[]} Orte mit ihren Kennungen.
         */
        filterLocations() {
            return /** @type {FilterLocation[]} */ (/** @type {unknown} */ (this.locations))
        },
    },
    methods: {
        renderReport() {
            submitReportForm(route('reports.render', { report: 'singleMinistry' }), {
                cities: this.myCities,
                locations: this.myLocations,
                ministries: this.mySelectedMinistries,
                start: this.myStart,
                end: this.myEnd,
                file_format: this.myFileFormat,
                includeHeader: this.includeHeader,
            })
        },
    },
}
</script>

<style scoped></style>
